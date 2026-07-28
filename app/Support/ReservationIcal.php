<?php

namespace App\Support;

use App\Models\Reservation;
use App\Models\RestaurantSettings;
use App\Models\Tenant;
use Carbon\CarbonInterface;

class ReservationIcal
{
    public static function forReservation(Reservation $reservation): string
    {
        $reservation->loadMissing(['guest', 'table']);

        $tenant = Tenant::query()->find($reservation->tenant_id);
        $settings = RestaurantSettings::query()
            ->where('tenant_id', $reservation->tenant_id)
            ->first();

        $restaurantName = $settings?->display_name ?: ($tenant?->name ?? 'Restaurant');
        $guestUrl = rtrim(config('seatly.guest_portal_url', config('app.url')), '/')
            .'/book/'.($tenant?->slug ?? 'restaurant').'/reservations/'.$reservation->token;

        $descriptionParts = [
            $reservation->persons.' Personen',
        ];

        if ($reservation->table?->name) {
            $descriptionParts[] = 'Tisch: '.$reservation->table->name;
        }

        $descriptionParts[] = 'Details: '.$guestUrl;

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Seatly//Reservation//DE',
            'BEGIN:VEVENT',
            'UID:reservation-'.$reservation->token.'@seatly',
            'DTSTAMP:'.self::formatDateTime(now()),
            'DTSTART:'.self::formatDateTime($reservation->start_time),
            'DTEND:'.self::formatDateTime($reservation->end_time),
            'SUMMARY:'.self::escape('Reservierung bei '.$restaurantName),
            'DESCRIPTION:'.self::escape(implode('. ', $descriptionParts)),
        ];

        if ($settings?->address) {
            $lines[] = 'LOCATION:'.self::escape($settings->address);
        }

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines);
    }

    private static function formatDateTime(CarbonInterface $date): string
    {
        return $date->utc()->format('Ymd\THis\Z');
    }

    private static function escape(string $value): string
    {
        return str_replace(
            ['\\', ';', ',', "\n", "\r"],
            ['\\\\', '\\;', '\\,', '\\n', ''],
            $value,
        );
    }
}
