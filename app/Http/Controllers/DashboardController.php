<?php

namespace App\Http\Controllers;

use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Concerns\ApiResponses;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use App\Models\Table;
use App\Services\AvailabilityService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    use ApiResponses;

    public function __construct(private AvailabilityService $availabilityService) {}

    public function stats(): JsonResponse
    {
        $today = Carbon::today();
        $now = now();
        $settings = RestaurantSettings::currentOrCreate();
        $tenantId = tenant()->getTenantKey();

        $pendingCount = Reservation::query()
            ->where('status', ReservationStatus::Pending)
            ->count();

        $confirmedToday = Reservation::query()
            ->where('status', ReservationStatus::Confirmed)
            ->whereDate('start_time', $today)
            ->count();

        $guestsToday = (int) Reservation::query()
            ->whereDate('start_time', $today)
            ->whereIn('status', ReservationStatus::occupying())
            ->sum('persons');

        $occupiedTablesNow = Reservation::query()
            ->whereIn('status', ReservationStatus::occupying())
            ->whereNotNull('table_id')
            ->where('start_time', '<=', $now)
            ->where('end_time', '>', $now->copy()->subMinutes($settings->turnover_time))
            ->distinct('table_id')
            ->count('table_id');

        $noShowLast7Days = Reservation::query()
            ->where('status', ReservationStatus::NoShow)
            ->where('start_time', '>=', $now->copy()->subDays(7))
            ->count();

        $cancelledLast7Days = Reservation::query()
            ->where('status', ReservationStatus::Cancelled)
            ->where('updated_at', '>=', $now->copy()->subDays(7))
            ->count();

        $activeTables = Table::query()->where('status', 'active')->count();
        $slotsToday = $this->countPossibleSlotsToday($settings, $tenantId);
        $bookedSlotsToday = Reservation::query()
            ->whereDate('start_time', $today)
            ->whereIn('status', ReservationStatus::occupying())
            ->count();

        $maxSlots = max(1, $activeTables * max(1, $slotsToday));
        $utilizationPercent = round(min(100, ($bookedSlotsToday / $maxSlots) * 100), 1);

        $onlineVsWalkin = [
            'online' => Reservation::query()
                ->whereDate('start_time', $today)
                ->where('source', ReservationSource::Online)
                ->count(),
            'walkin' => Reservation::query()
                ->whereDate('start_time', $today)
                ->where('source', ReservationSource::Walkin)
                ->count(),
        ];

        return $this->success([
            'pending_count' => $pendingCount,
            'confirmed_today' => $confirmedToday,
            'guests_today' => $guestsToday,
            'occupied_tables_now' => $occupiedTablesNow,
            'no_show_last_7_days' => $noShowLast7Days,
            'cancelled_last_7_days' => $cancelledLast7Days,
            'utilization_percent' => $utilizationPercent,
            'online_vs_walkin' => $onlineVsWalkin,
        ]);
    }

    protected function countPossibleSlotsToday(RestaurantSettings $settings, string $tenantId): int
    {
        $date = Carbon::today()->toDateString();
        $slots = $this->availabilityService->getSlots($tenantId, $date, 1);

        return count($slots);
    }
}
