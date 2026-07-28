<?php

namespace App\Http\Controllers;

use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Concerns\ApiResponses;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use App\Services\AvailabilityService;
use App\Services\ReservationConflictService;
use App\Services\ReservationMailService;
use App\Services\ReservationStaffNotifier;
use App\Services\TableAssignmentService;
use App\Support\Allergies;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ReservationController extends Controller
{
    use ApiResponses;

    public function __construct(
        private AvailabilityService $availabilityService,
        private TableAssignmentService $tableAssignmentService,
        private ReservationConflictService $reservationConflictService,
        private ReservationMailService $reservationMailService,
        private ReservationStaffNotifier $reservationStaffNotifier,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'date' => ['sometimes', 'date'],
            'status' => ['sometimes', 'string', 'in:'.implode(',', array_column(ReservationStatus::cases(), 'value'))],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $query = Reservation::query()
            ->with(['guest', 'table']);

        if ($request->filled('status')) {
            $query->where('status', ReservationStatus::from($request->input('status')));
        }

        if ($request->filled('date')) {
            $query->whereDate('start_time', Carbon::parse($request->input('date')));
        }

        if ($request->input('status') === ReservationStatus::Pending->value) {
            $query->orderBy('start_time');
        } else {
            $query->orderByDesc('start_time');
        }

        return $this->success($query->get());
    }

    public function show(string $id): JsonResponse
    {
        $reservation = Reservation::query()
            ->with(['guest', 'table'])
            ->find($id);

        if (! $reservation) {
            return $this->notFound();
        }

        return $this->success($reservation);
    }

    public function store(Request $request): JsonResponse
    {
        $settings = RestaurantSettings::query()->firstOrFail();

        $validator = Validator::make($request->all(), [
            'date' => ['required', 'date', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],
            'persons' => ['required', 'integer', 'min:1', 'max:'.$settings->max_party_size],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'allergy_selections' => ['nullable', 'array'],
            'allergy_selections.*' => ['string', Rule::in(Allergies::options())],
            'allergies' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $validated = $validator->validated();
        $validated['allergies'] = Allergies::format(
            $validated['allergy_selections'] ?? null,
            $validated['allergies'] ?? null,
        );
        unset($validated['allergy_selections']);
        $tenantId = tenant()->getTenantKey();

        $startTime = Carbon::parse($validated['date'].' '.$validated['time']);
        $endTime = $startTime->copy()->addMinutes($settings->default_duration);

        if ($startTime->isPast()) {
            return response()->json([
                'success' => false,
                'message' => 'Der gewählte Zeitslot liegt in der Vergangenheit',
            ], 422);
        }

        $reservation = DB::transaction(function () use ($validated, $tenantId, $startTime, $endTime, $settings) {
            RestaurantSettings::query()
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->availabilityService->isSlotAvailable(
                $tenantId,
                $validated['date'],
                $validated['time'],
                (int) $validated['persons'],
            )) {
                return null;
            }

            $guest = Guest::query()->create([
                'tenant_id' => $tenantId,
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'] ?? null,
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'allergies' => $validated['allergies'] ?? null,
            ]);

            $reservation = Reservation::query()->create([
                'tenant_id' => $tenantId,
                'guest_id' => $guest->id,
                'persons' => $validated['persons'],
                'start_time' => $startTime,
                'end_time' => $endTime,
                'status' => ReservationStatus::Pending,
                'source' => ReservationSource::Online,
                'notes' => $validated['notes'] ?? null,
            ]);

            $guest->update(['reservation_id' => $reservation->id]);

            return $reservation->load('guest');
        });

        if (! $reservation) {
            return response()->json([
                'success' => false,
                'message' => 'Der gewählte Zeitslot ist nicht mehr verfügbar',
            ], 422);
        }

        $this->reservationMailService->sendRequestReceived($reservation);
        $this->reservationStaffNotifier->notifyNewRequest($reservation);

        return $this->created($reservation);
    }

    public function showByToken(string $token): JsonResponse
    {
        $reservation = $this->findReservationByToken($token);

        if (! $reservation) {
            return $this->notFound();
        }

        return $this->success($reservation);
    }

    public function statusByToken(string $token): JsonResponse
    {
        $reservation = Reservation::query()
            ->where('token', $token)
            ->first(['id', 'status', 'start_time', 'updated_at']);

        if (! $reservation) {
            return $this->notFound();
        }

        return $this->success([
            'id' => $reservation->id,
            'status' => $reservation->status->value,
            'start_time' => $reservation->start_time,
            'updated_at' => $reservation->updated_at,
        ]);
    }

    public function cancelByToken(string $token): JsonResponse
    {
        $reservation = $this->findReservationByToken($token);

        if (! $reservation) {
            return $this->notFound();
        }

        if ($reservation->status === ReservationStatus::Cancelled) {
            return $this->success($reservation);
        }

        if ($reservation->status !== ReservationStatus::Pending && $reservation->status !== ReservationStatus::Confirmed) {
            return response()->json([
                'success' => false,
                'message' => 'Diese Reservierung kann nicht mehr storniert werden',
            ], 422);
        }

        if ($reservation->status === ReservationStatus::Confirmed && $reservation->start_time->isPast()) {
            return response()->json([
                'success' => false,
                'message' => 'Bestätigte Reservierungen in der Vergangenheit können nicht storniert werden',
            ], 422);
        }

        $previousStatus = $reservation->status;
        $reservation->update(['status' => ReservationStatus::Cancelled]);
        $reservation->refresh()->load(['guest', 'table']);

        $this->reservationMailService->notifyStatusChange(
            $reservation,
            $previousStatus,
            ReservationStatus::Cancelled,
            guestInitiated: true,
        );
        $this->reservationStaffNotifier->notifyGuestCancelled($reservation);

        return $this->success($reservation);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $reservation = Reservation::query()->find($id);

        if (! $reservation) {
            return $this->notFound();
        }

        $validator = Validator::make($request->all(), [
            'persons' => ['sometimes', 'integer', 'min:1'],
            'start_time' => ['sometimes', 'date'],
            'duration_minutes' => ['sometimes', 'integer', 'min:15', 'max:480'],
            'notes' => ['nullable', 'string', 'max:500'],
            'status' => ['sometimes', 'in:pending,confirmed,cancelled,no_show'],
            'table_id' => ['nullable', 'exists:tables,id'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $validated = $validator->validated();
        $startTime = isset($validated['start_time'])
            ? Carbon::parse($validated['start_time'])
            : $reservation->start_time->copy();

        if (isset($validated['duration_minutes'])) {
            $endTime = $startTime->copy()->addMinutes($validated['duration_minutes']);
            $validated['end_time'] = $endTime;
            unset($validated['duration_minutes']);
        } elseif (isset($validated['start_time'])) {
            $durationMinutes = $reservation->start_time->diffInMinutes($reservation->end_time);
            $endTime = $startTime->copy()->addMinutes($durationMinutes);
            $validated['end_time'] = $endTime;
        } else {
            $endTime = $reservation->end_time->copy();
        }

        $tableId = array_key_exists('table_id', $validated)
            ? $validated['table_id']
            : $reservation->table_id;

        $nextStatus = isset($validated['status'])
            ? ReservationStatus::from($validated['status'])
            : $reservation->status;

        if (in_array($nextStatus, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)) {
            if ($this->reservationConflictService->hasConflict($reservation, $tableId, $startTime, $endTime)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Der Tisch ist zu diesem Zeitpunkt bereits belegt',
                ], 422);
            }
        }

        $previousStatus = $reservation->status;
        $reservation->update($validated);
        $reservation->load(['guest', 'table']);

        if (isset($validated['status'])) {
            $this->reservationMailService->notifyStatusChange(
                $reservation,
                $previousStatus,
                ReservationStatus::from($validated['status']),
            );
        }

        return $this->success($reservation);
    }

    public function destroy(string $id): JsonResponse
    {
        $reservation = Reservation::query()->with('guest')->find($id);

        if (! $reservation) {
            return $this->notFound();
        }

        if ($reservation->status === ReservationStatus::Cancelled) {
            return $this->success($reservation->load(['guest', 'table']));
        }

        $previousStatus = $reservation->status;
        $reservation->update(['status' => ReservationStatus::Cancelled]);
        $reservation->refresh()->load(['guest', 'table']);

        $this->reservationMailService->notifyStatusChange(
            $reservation,
            $previousStatus,
            ReservationStatus::Cancelled,
        );

        return $this->success($reservation);
    }

    public function confirm(string $id): JsonResponse
    {
        $result = DB::transaction(function () use ($id) {
            $reservation = Reservation::query()
                ->with('guest')
                ->lockForUpdate()
                ->find($id);

            if (! $reservation) {
                return ['type' => 'not_found'];
            }

            if ($reservation->status === ReservationStatus::Confirmed) {
                return ['type' => 'success', 'reservation' => $reservation->load(['guest', 'table'])];
            }

            if ($reservation->status === ReservationStatus::Cancelled) {
                return ['type' => 'cancelled'];
            }

            RestaurantSettings::query()
                ->where('tenant_id', $reservation->tenant_id)
                ->lockForUpdate()
                ->first();

            $table = $this->tableAssignmentService->assign($reservation);

            if (! $table) {
                return ['type' => 'no_table'];
            }

            $reservation->update([
                'status' => ReservationStatus::Confirmed,
                'table_id' => $table->id,
            ]);

            return ['type' => 'confirmed', 'reservation' => $reservation->refresh()->load(['guest', 'table'])];
        });

        return match ($result['type']) {
            'not_found' => $this->notFound(),
            'cancelled' => response()->json([
                'success' => false,
                'message' => 'Stornierte Reservierungen können nicht bestätigt werden',
            ], 422),
            'no_table' => response()->json([
                'success' => false,
                'message' => 'Kein freier Tisch für diese Reservierung verfügbar',
            ], 422),
            'confirmed' => tap(
                $this->success($result['reservation']),
                fn () => $this->reservationMailService->sendConfirmed($result['reservation']),
            ),
            'success' => $this->success($result['reservation']),
            default => $this->notFound(),
        };
    }

    public function walkin(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'persons' => ['required', 'integer', 'min:1'],
            'table_id' => ['nullable', 'exists:tables,id'],
            'start_time' => ['nullable', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:15'],
            'notes' => ['nullable', 'string', 'max:500'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'allergy_selections' => ['nullable', 'array'],
            'allergy_selections.*' => ['string', Rule::in(Allergies::options())],
            'allergies' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $validated = $validator->validated();
        $validated['allergies'] = Allergies::format(
            $validated['allergy_selections'] ?? null,
            $validated['allergies'] ?? null,
        );
        unset($validated['allergy_selections']);
        $settings = RestaurantSettings::query()->firstOrFail();
        $tenantId = tenant()->getTenantKey();
        $startTime = ! empty($validated['start_time'])
            ? Carbon::parse($validated['start_time'])
            : now();
        $durationMinutes = $validated['duration_minutes'] ?? $settings->default_duration;
        $endTime = $startTime->copy()->addMinutes($durationMinutes);
        $tableId = $validated['table_id'] ?? null;

        if ($this->reservationConflictService->hasTableConflict(
            $tenantId,
            $tableId,
            $startTime,
            $endTime,
        )) {
            return response()->json([
                'success' => false,
                'message' => 'Der Tisch ist zu diesem Zeitpunkt bereits belegt',
            ], 422);
        }

        $reservation = DB::transaction(function () use ($validated, $tenantId, $startTime, $endTime, $tableId) {
            $guestId = null;

            if (! empty($validated['first_name']) || ! empty($validated['email'])) {
                $guest = Guest::query()->create([
                    'tenant_id' => $tenantId,
                    'first_name' => $validated['first_name'] ?? 'Walk-in',
                    'last_name' => $validated['last_name'] ?? null,
                    'email' => $validated['email'] ?? null,
                    'phone' => $validated['phone'] ?? null,
                    'allergies' => $validated['allergies'] ?? null,
                ]);
                $guestId = $guest->id;
            }

            $reservation = Reservation::query()->create([
                'tenant_id' => $tenantId,
                'guest_id' => $guestId,
                'table_id' => $tableId,
                'persons' => $validated['persons'],
                'start_time' => $startTime,
                'end_time' => $endTime,
                'status' => ReservationStatus::Confirmed,
                'source' => ReservationSource::Walkin,
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($guestId) {
                Guest::query()->whereKey($guestId)->update(['reservation_id' => $reservation->id]);
            }

            return $reservation->load(['guest', 'table']);
        });

        return $this->created($reservation);
    }

    public function updateGuest(Request $request, string $id): JsonResponse
    {
        $reservation = Reservation::query()->with('guest')->find($id);

        if (! $reservation) {
            return $this->notFound();
        }

        $validator = Validator::make($request->all(), [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'allergy_selections' => ['nullable', 'array'],
            'allergy_selections.*' => ['string', Rule::in(Allergies::options())],
            'allergies' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $validated = $validator->validated();
        $guestData = [
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'] ?? null,
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
        ];

        if (array_key_exists('allergy_selections', $validated) || array_key_exists('allergies', $validated)) {
            $guestData['allergies'] = Allergies::format(
                $validated['allergy_selections'] ?? null,
                $validated['allergies'] ?? null,
            );
        }

        $tenantId = tenant()->getTenantKey();

        if ($reservation->guest) {
            $reservation->guest->update($guestData);
        } else {
            $guest = Guest::query()->create([
                'tenant_id' => $tenantId,
                'reservation_id' => $reservation->id,
                ...$guestData,
            ]);
            $reservation->update(['guest_id' => $guest->id]);
        }

        return $this->success($reservation->fresh()->load(['guest', 'table']));
    }

    protected function findReservationByToken(string $token): ?Reservation
    {
        return Reservation::query()
            ->with(['guest', 'table'])
            ->where('token', $token)
            ->first();
    }
}
