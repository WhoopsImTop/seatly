<?php

namespace App\Mail;

use App\Mail\Concerns\BookingMailData;
use App\Models\Reservation;
use App\Support\ReservationIcal;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingConfirmedMail extends Mailable
{
    use BookingMailData;
    use Queueable;
    use SerializesModels;

    public function __construct(public Reservation $reservation) {}

    public function envelope(): Envelope
    {
        return $this->guestEnvelope($this->reservation, 'Reservierung bestätigt');
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.booking',
            with: array_merge($this->buildBookingData($this->reservation), [
                'headline' => 'Ihre Reservierung ist bestätigt',
                'intro' => 'Wir freuen uns auf Ihren Besuch.',
            ]),
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn () => ReservationIcal::forReservation($this->reservation),
                'reservierung.ics',
            )->withMime('text/calendar'),
        ];
    }
}
