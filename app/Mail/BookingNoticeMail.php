<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

final class BookingNoticeMail extends Mailable
{
    private const REVIEW_REASONS = [
        'additional_payment' => 'Chuyển thêm sau khi đơn đã thanh toán',
        'outside_window' => 'Ngoài thời hạn thanh toán hoặc xử lý',
        'amount_mismatch' => 'Sai số tiền',
        'not_payable' => 'Đơn không đủ điều kiện thanh toán',
        'prior_discrepancy' => 'Đơn đã có giao dịch sai lệch trước đó',
    ];

    private function __construct(
        public Booking $booking,
        public string $title,
        public ?string $greeting,
        public array $lines,
        public array $rows,
        public string $path = '/my-bookings',
        public string $button = 'Xem đặt chỗ của tôi',
    ) {}

    public static function officeReceipt(Booking $booking): self
    {
        $lines = ['TourBook đã thu đủ tiền tại văn phòng. Bạn không cần thanh toán thêm.'];
        if ($booking->status === 'pending') {
            $lines[] = 'TourBook sẽ gửi email riêng khi đơn được xác nhận.';
        }
        return new self($booking, 'Đã nhận thanh toán', self::name($booking), $lines, [
            'Số tiền đã thu' => self::money($booking->total_price),
            'Thời điểm ghi nhận' => now()->format('H:i:s d/m/Y'),
        ]);
    }

    public static function paymentReview(Booking $booking, array $event): self
    {
        $lines = [
            'TourBook đã nhận một khoản chuyển khoản cho đơn này nhưng cần kiểm tra thêm trước khi ghi nhận.',
            'Vui lòng không chuyển thêm tiền. TourBook sẽ liên hệ với bạn sau khi đối soát.',
        ];
        if ($booking->status === 'cancelled') {
            $lines[] = 'Đơn này đã bị hủy và chỗ đã được trả lại. Khoản chuyển này không khôi phục đặt chỗ.';
        }
        return new self($booking, 'Giao dịch đang được đối soát', self::name($booking), $lines, self::transfer($event));
    }

    public static function paymentReviewForAdmin(Booking $booking, array $event, string $outcome): self
    {
        return new self($booking, '[Đối soát] Giao dịch bất thường', null, [
            'Lý do: '.(self::REVIEW_REASONS[$outcome] ?? 'Cần kiểm tra').'.',
            'Đối chiếu với sao kê MB trước khi liên hệ khách.',
        ], self::transfer($event) + ['Giá đơn' => self::money($booking->total_price)],
            '/admin/bookings', 'Mở quản lý đặt chỗ');
    }

    public static function paidAndConfirmed(Booking $booking, int $amount): self
    {
        return new self($booking, '[Đã thanh toán] Đơn tự xác nhận', null, [
            'SePay đã ghi nhận đủ tiền và đơn đã được tự động xác nhận. Bạn không cần duyệt.',
        ], ['Số tiền đã nhận' => self::money($amount)], '/admin/bookings', 'Mở quản lý đặt chỗ');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title.' - '.$this->booking->booking_code);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.booking-notice');
    }

    private static function name(Booking $booking): string
    {
        return $booking->customers->first()?->full_name ?: ($booking->user?->name ?: 'bạn');
    }

    private static function money(string|int|float $amount): string
    {
        return number_format((float) $amount, 0, ',', '.').' VNĐ';
    }

    private static function transfer(array $event): array
    {
        return [
            'Số tiền chuyển' => self::money($event['transferAmount']),
            'Giờ chuyển' => Carbon::parse($event['transactionDate'], 'Asia/Ho_Chi_Minh')->format('H:i:s d/m/Y'),
            'Mã tham chiếu ngân hàng' => ($event['referenceCode'] ?? null) ?: '—',
        ];
    }
}
