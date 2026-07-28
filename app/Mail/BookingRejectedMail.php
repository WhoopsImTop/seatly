<?php

namespace App\Mail;

use App\Mail\Concerns\BookingMailData;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingRejectedMail extends Mailable
{
    use BookingMailData;
    use Queueable;
    use SerializesModels;

    public function __construct(public Reservation $reservation) {}

    public function envelope(): Envelope
    {
        return $this->guestEnvelope($this->reservation, 'Reservierungsanfrage abgelehnt');
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.booking',
            with: array_merge($this->buildBookingData($this->reservation), [
                'headline' => 'Ihre Reservierungsanfrage konnte nicht angenommen werden',
                'intro' => 'Leider können wir Ihre Anfrage zu diesem Zeitpunkt nicht bestätigen. Bei Fragen kontaktieren Sie uns gerne direkt.',
            ]),
        );
    }
}
