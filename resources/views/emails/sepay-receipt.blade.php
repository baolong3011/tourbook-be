<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Xác nhận thanh toán SePay</title>
</head>
<body style="margin:0;background:#f1f5f9;font:15px/1.6 Arial,sans-serif;color:#14233b">
<div style="display:none;max-height:0;overflow:hidden">TourBook đã nhận đủ tiền cho đơn {{ $booking->booking_code }}.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
    <tr><td align="center" style="padding:24px 10px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border-radius:16px;text-align:left">
            <tr><td style="padding:24px">
                <strong style="color:#007acc;font-size:21px">TourBook</strong>
                <h1 style="font-size:23px;line-height:1.3;margin:16px 0">Thanh toán thành công</h1>
                <p>Chào {{ $customerName ?: 'bạn' }},</p>
                <p>TourBook đã nhận đủ tiền chuyển khoản qua VietQR cho tour <strong>{{ $booking->tour?->title }}</strong>. Bạn không cần chuyển thêm tiền.</p>
                <table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f9ff;border-radius:12px;padding:14px;font-size:14px">
                    <tr>
                        <td colspan="2" style="padding-bottom:12px;color:#116044">Số tiền đã nhận<br>
                            <strong style="font-size:24px">{{ number_format($amountVnd, 0, ',', '.') }} VNĐ</strong>
                        </td>
                    </tr>
                    <tr><td style="padding:4px 0">Mã đặt chỗ</td><td align="right"><strong>{{ $booking->booking_code }}</strong></td></tr>
                    <tr><td style="padding:4px 0">Mã giao dịch SePay</td><td align="right">{{ $booking->payment_reference }}</td></tr>
                    <tr><td style="padding:4px 0">Giờ Việt Nam</td><td align="right">{{ $paymentTime }}</td></tr>
                    <tr><td style="padding:4px 0">Khởi hành</td><td align="right">{{ $booking->departure_date?->format('d/m/Y') }}</td></tr>
                    @if ($booking->return_date)
                        <tr><td style="padding:4px 0">Kết thúc</td><td align="right">{{ $booking->return_date->format('d/m/Y') }}</td></tr>
                    @endif
                    <tr><td style="padding:4px 0">Số khách</td><td align="right">{{ $booking->participants }}</td></tr>
                </table>
                <p>Email này xác nhận bạn đã thanh toán. TourBook sẽ thông báo riêng khi duyệt đặt chỗ.</p>
                <a href="{{ config('app.frontend_url') }}/my-bookings" style="display:inline-block;background:#0071bc;color:#fff;text-decoration:none;font-weight:bold;padding:11px 22px;border-radius:24px">Xem đặt chỗ của tôi</a>
                <p style="border-top:1px solid #e2e8f0;padding-top:16px;margin:24px 0 0;color:#475569;font-size:14px">
                    Khi cần hỗ trợ, hãy cung cấp mã đặt chỗ của bạn.<br>
                    <a href="tel:0358201921" style="color:#0369a1">0358201921</a> ·
                    <a href="mailto:{{ config('mail.from.address') }}" style="color:#0369a1">{{ config('mail.from.address') }}</a>
                </p>
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
