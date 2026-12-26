<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NewBookingAdminMail extends Mailable
{
    use Queueable, SerializesModels;

    public $booking;

    public function __construct(Booking $booking)
    {
        $this->booking = $booking;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '[Booking mới] ' . $this->booking->booking_code . ' — ' . ($this->booking->tour->title ?? 'Tour'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.new-booking-admin',
            with: [
                'booking' => $this->booking,
            ]
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
