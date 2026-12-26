<!doctype html>
<html lang="vi"><body style="font:16px/1.6 Arial,sans-serif;color:#14233b">
<main style="max-width:560px;margin:auto;padding:24px">
    <strong style="color:#007acc">TourBook · VNPAY Sandbox</strong>
    <h2>Thanh toán thử nghiệm thành công</h2>
    <p>TourBook đã ghi nhận giao dịch thử nghiệm cho tour <strong>{{ $booking->tour?->title }}</strong>.</p>
    <p>Mã đặt chỗ <strong>{{ $booking->booking_code }}</strong><br>
       Mã giao dịch VNPAY <strong>{{ $booking->payment_reference }}</strong><br>
       Số tiền <strong>{{ $booking->formatted_total_price }}</strong></p>
    <p>Đây là giao dịch Sandbox, không thu tiền thật. Trạng thái duyệt đặt chỗ được cập nhật riêng.</p>
    <a href="{{ config('app.frontend_url') }}/my-bookings">Xem đặt chỗ của tôi</a>
</main>
</body></html>
