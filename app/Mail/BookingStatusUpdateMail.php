<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingStatusUpdateMail extends Mailable
{
    use Queueable, SerializesModels;

    public $booking;

    public function __construct(Booking $booking, public bool $customerCancelled = false, public ?string $reason = null)
    {
        $this->booking = $booking;
    }

    public function envelope(): Envelope
    {
        $subjects = [
            'confirmed' => $this->booking->payment_method === 'vnpay' ? 'Đơn thử nghiệm đã được xác nhận' : 'Đặt chỗ đã được xác nhận',
            'completed' => 'Chuyến đi đã hoàn thành',
            'cancelled' => $this->customerCancelled ? 'Xác nhận hủy đặt tour' : 'Đặt chỗ đã bị hủy',
            'refunded'  => 'Hoàn tiền thành công',
            'pending'   => 'Cập nhật đặt chỗ',
        ];

        $subject = $subjects[$this->booking->status] ?? 'Cập nhật đặt chỗ';

        return new Envelope(
            subject: $subject . ' — ' . $this->booking->booking_code,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.booking-status-update',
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
