<?php

namespace App\Mail;

use App\Mail\Concerns\BookingMailData;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingRequestMail extends Mailable
{
    use BookingMailData;
    use Queueable;
    use SerializesModels;

    public function __construct(public Reservation $reservation) {}

    public function envelope(): Envelope
    {
        return $this->guestEnvelope($this->reservation, 'Ihre Reservierungsanfrage');
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.booking',
            with: array_merge($this->buildBookingData($this->reservation), [
                'headline' => 'Reservierungsanfrage eingegangen',
                'intro' => 'Vielen Dank für Ihre Anfrage. Wir bestätigen Ihre Reservierung in Kürze.',
            ]),
        );
    }
}
