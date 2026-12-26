<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

final class SepayReceiptMail extends Mailable
{
    public function __construct(
        public Booking $booking,
        public ?string $customerName,
        public int $amountVnd,
        public string $transferredAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Xác nhận thanh toán SePay - '.$this->booking->booking_code);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.sepay-receipt', with: [
            'paymentTime' => Carbon::parse($this->transferredAt, 'Asia/Ho_Chi_Minh')->format('H:i:s d/m/Y'),
        ]);
    }
}
