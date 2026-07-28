<?php

namespace App\Services;

use App\Jobs\SendStaffPushNotification;
use App\Models\Reservation;

class ReservationStaffNotifier
{
    public function notifyNewRequest(Reservation $reservation): void
    {
        $reservation->loadMissing('guest');

        $guestName = $this->guestName($reservation);
        $time = $reservation->start_time->timezone(config('app.timezone'))
            ->format('d.m.Y H:i');

        $this->dispatch($reservation->tenant_id, [
            'title' => 'Neue Buchungsanfrage',
            'body' => "{$guestName} · {$time} · {$reservation->persons} Pers.",
            'url' => '/dashboard/reservierungen?reservation='.$reservation->id,
            'tag' => 'reservation-request-'.$reservation->id,
        ]);
    }

    public function notifyGuestCancelled(Reservation $reservation): void
    {
        $reservation->loadMissing('guest');

        $guestName = $this->guestName($reservation);
        $time = $reservation->start_time->timezone(config('app.timezone'))
            ->format('d.m.Y H:i');

        $this->dispatch($reservation->tenant_id, [
            'title' => 'Reservierung storniert',
            'body' => "{$guestName} · {$time} · {$reservation->persons} Pers.",
            'url' => '/dashboard/reservierungen?reservation='.$reservation->id,
            'tag' => 'reservation-cancelled-'.$reservation->id,
        ]);
    }

    /**
     * @param  array{title: string, body: string, url?: string, tag?: string}  $payload
     */
    protected function dispatch(string $tenantId, array $payload): void
    {
        SendStaffPushNotification::dispatch($tenantId, $payload);
    }

    protected function guestName(Reservation $reservation): string
    {
        $guest = $reservation->guest;
        $name = trim(implode(' ', array_filter([
            $guest?->first_name,
            $guest?->last_name,
        ])));

        return $name !== '' ? $name : 'Gast';
    }
}
