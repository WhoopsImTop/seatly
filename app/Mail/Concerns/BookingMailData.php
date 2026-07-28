<?php

namespace App\Mail\Concerns;

use App\Models\Reservation;
use App\Models\RestaurantSettings;
use App\Models\Tenant;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;

trait BookingMailData
{
    protected function buildBookingData(Reservation $reservation): array
    {
        $reservation->loadMissing(['guest', 'table']);
        $tenant = Tenant::query()->find($reservation->tenant_id);
        $settings = RestaurantSettings::query()
            ->where('tenant_id', $reservation->tenant_id)
            ->first();

        $guestUrl = rtrim(config('seatly.guest_portal_url', config('app.url')), '/')
            .'/book/'.($tenant?->slug ?? 'restaurant').'/reservations/'.$reservation->token;

        $dashboardUrl = rtrim(config('seatly.guest_portal_url', config('app.url')), '/')
            .'/dashboard/reservierungen?reservation='.$reservation->id;

        $guest = $reservation->guest;
        $guestName = trim(implode(' ', array_filter([
            $guest?->first_name,
            $guest?->last_name,
        ]))) ?: 'Gast';

        return [
            'restaurantName' => $settings?->display_name ?: ($tenant?->name ?? 'Restaurant'),
            'logoUrl' => $this->absoluteLogoUrl($settings),
            'date' => $reservation->start_time->format('d.m.Y'),
            'time' => $reservation->start_time->format('H:i'),
            'persons' => $reservation->persons,
            'notes' => $reservation->notes,
            'guestUrl' => $guestUrl,
            'dashboardUrl' => $dashboardUrl,
            'tableName' => $reservation->table?->name,
            'guestName' => $guestName,
            'guestEmail' => $guest?->email,
            'guestPhone' => $guest?->phone,
            'guestAllergies' => $guest?->allergies,
            'contactEmail' => $settings?->contact_email,
            'contactPhone' => $settings?->contact_phone,
            'address' => $settings?->address,
        ];
    }

    protected function guestEnvelope(Reservation $reservation, string $subject): Envelope
    {
        $tenant = Tenant::query()->find($reservation->tenant_id);
        $settings = RestaurantSettings::query()
            ->where('tenant_id', $reservation->tenant_id)
            ->first();

        $restaurantName = $settings?->display_name ?: ($tenant?->name ?? 'Restaurant');

        $replyTo = [];

        if ($settings?->contact_email) {
            $replyTo[] = new Address(
                $settings->contact_email,
                $settings->display_name ?: null,
            );
        }

        return new Envelope(
            from: new Address(config('mail.from.address'), $restaurantName),
            subject: $subject,
            replyTo: $replyTo,
        );
    }

    protected function absoluteLogoUrl(?RestaurantSettings $settings): ?string
    {
        if (! $settings?->logo_url) {
            return null;
        }

        $logoUrl = $settings->logo_url;

        if (str_starts_with($logoUrl, 'http://') || str_starts_with($logoUrl, 'https://')) {
            return $logoUrl;
        }

        return rtrim(config('app.url'), '/').'/'.ltrim($logoUrl, '/');
    }
}
