<?php

namespace App\Mail;

use App\Mail\Concerns\BookingMailData;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingRequestRestaurantMail extends Mailable
{
    use BookingMailData;
    use Queueable;
    use SerializesModels;

    public function __construct(public Reservation $reservation) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Neue Reservierungsanfrage',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.booking-restaurant',
            with: array_merge($this->buildBookingData($this->reservation), [
                'headline' => 'Neue Reservierungsanfrage',
                'intro' => 'Es liegt eine neue Online-Reservierungsanfrage vor.',
            ]),
        );
    }
}
