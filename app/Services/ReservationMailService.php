<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Mail\BookingCancelledMail;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingRejectedMail;
use App\Mail\BookingRequestMail;
use App\Mail\BookingRequestRestaurantMail;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use Illuminate\Support\Facades\Mail;

class ReservationMailService
{
    public function sendRequestReceived(Reservation $reservation): void
    {
        $this->sendToGuest($reservation, new BookingRequestMail($reservation));
        $this->sendToRestaurant($reservation);
    }

    public function sendConfirmed(Reservation $reservation): void
    {
        $this->sendToGuest($reservation, new BookingConfirmedMail($reservation));
    }

    public function sendCancelledByGuest(Reservation $reservation): void
    {
        $this->sendToGuest($reservation, new BookingCancelledMail($reservation));
    }

    public function sendRejected(Reservation $reservation): void
    {
        $this->sendToGuest($reservation, new BookingRejectedMail($reservation));
    }

    public function sendCancelledByRestaurant(Reservation $reservation): void
    {
        $this->sendToGuest($reservation, new BookingCancelledMail($reservation));
    }

    public function notifyStatusChange(
        Reservation $reservation,
        ReservationStatus $previousStatus,
        ReservationStatus $newStatus,
        bool $guestInitiated = false,
    ): void {
        if ($previousStatus === $newStatus) {
            return;
        }

        if ($newStatus === ReservationStatus::Confirmed) {
            $this->sendConfirmed($reservation);

            return;
        }

        if ($newStatus === ReservationStatus::Cancelled) {
            if ($guestInitiated) {
                $this->sendCancelledByGuest($reservation);

                return;
            }

            if ($previousStatus === ReservationStatus::Pending) {
                $this->sendRejected($reservation);

                return;
            }

            $this->sendCancelledByRestaurant($reservation);
        }
    }

    protected function sendToGuest(Reservation $reservation, object $mailable): void
    {
        $reservation->loadMissing('guest');

        if (! $reservation->guest?->email) {
            return;
        }

        Mail::to($reservation->guest->email)->send($mailable);
    }

    protected function sendToRestaurant(Reservation $reservation): void
    {
        $settings = RestaurantSettings::query()
            ->where('tenant_id', $reservation->tenant_id)
            ->first();

        if (! $settings?->notification_email) {
            return;
        }

        Mail::to($settings->notification_email)->send(
            new BookingRequestRestaurantMail($reservation),
        );
    }
}
