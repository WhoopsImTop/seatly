<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use Carbon\Carbon;

class ReservationConflictService
{
    public function hasTableConflict(
        string $tenantId,
        ?int $tableId,
        Carbon $startTime,
        Carbon $endTime,
        ?int $excludeReservationId = null,
    ): bool {
        if ($tableId === null) {
            return false;
        }

        $settings = RestaurantSettings::query()
            ->where('tenant_id', $tenantId)
            ->first();

        $turnoverMinutes = $settings?->turnover_time ?? 0;

        return Reservation::query()
            ->where('tenant_id', $tenantId)
            ->where('table_id', $tableId)
            ->whereIn('status', ReservationStatus::occupying())
            ->when($excludeReservationId !== null, fn ($query) => $query->where('id', '!=', $excludeReservationId))
            ->where('start_time', '<', $endTime->copy()->addMinutes($turnoverMinutes))
            ->where('end_time', '>', $startTime)
            ->exists();
    }

    public function hasConflict(
        Reservation $reservation,
        ?int $tableId,
        Carbon $startTime,
        Carbon $endTime,
    ): bool {
        return $this->hasTableConflict(
            $reservation->tenant_id,
            $tableId,
            $startTime,
            $endTime,
            $reservation->id,
        );
    }
}
