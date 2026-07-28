<?php

namespace App\Observers;

use App\Models\Reservation;
use App\Models\ReservationHistory;

class ReservationObserver
{
    public function updating(Reservation $reservation): void
    {
        if (! $reservation->isDirty('status')) {
            return;
        }

        ReservationHistory::query()->create([
            'reservation_id' => $reservation->id,
            'old_status' => $reservation->getOriginal('status') instanceof \BackedEnum
                ? $reservation->getOriginal('status')->value
                : $reservation->getOriginal('status'),
            'new_status' => $reservation->status instanceof \BackedEnum
                ? $reservation->status->value
                : $reservation->status,
            'changed_by' => auth()->id(),
        ]);
    }
}
