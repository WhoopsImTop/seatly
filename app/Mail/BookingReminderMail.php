<?php

namespace App\Mail;

use App\Mail\Concerns\BookingMailData;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingReminderMail extends Mailable
{
    use BookingMailData;
    use Queueable;
    use SerializesModels;

    public function __construct(public Reservation $reservation) {}

    public function envelope(): Envelope
    {
        return $this->guestEnvelope($this->reservation, 'Erinnerung an Ihre Reservierung');
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.booking',
            with: array_merge($this->buildBookingData($this->reservation), [
                'headline' => 'Erinnerung an Ihre Reservierung',
                'intro' => 'Bald ist es so weit – wir erwarten Sie wie vereinbart.',
            ]),
        );
    }
}
