<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\TableStatus;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use App\Models\Table;

class TableAssignmentService
{
    public function assign(Reservation $reservation): ?Table
    {
        $settings = RestaurantSettings::query()
            ->where('tenant_id', $reservation->tenant_id)
            ->first();

        if (! $settings) {
            return null;
        }

        return Table::query()
            ->where('tenant_id', $reservation->tenant_id)
            ->where('capacity', '>=', $reservation->persons)
            ->where('status', TableStatus::Active)
            ->whereDoesntHave('reservations', function ($query) use ($reservation, $settings) {
                $query->whereIn('status', ReservationStatus::occupying())
                    ->where('id', '!=', $reservation->id)
                    ->where('start_time', '<', $reservation->end_time->copy()->addMinutes($settings->turnover_time))
                    ->where('end_time', '>', $reservation->start_time);
            })
            ->orderBy('capacity')
            ->first();
    }
}
