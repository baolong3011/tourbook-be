<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Cập nhật đặt chỗ - {{ $booking->booking_code }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f6f9; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, Helvetica, sans-serif; color:#0F172A; line-height:1.5;">

@php
    $config = [
        'confirmed' => [
            'emoji'   => '✅',
            'title'   => 'Đặt chỗ đã được xác nhận',
            'sub'     => 'Hẹn gặp bạn trong chuyến đi sắp tới!',
            'bg1'     => '#ECFDF5',
            'bg2'     => '#D1FAE5',
            'border'  => '#A7F3D0',
            'text'    => '#065F46',
            'message' => 'Tuyệt vời! Đặt chỗ của bạn đã được TourBook xác nhận chính thức. Chúng tôi sẽ chuẩn bị mọi thứ cho chuyến đi của bạn.',
        ],
        'completed' => [
            'emoji'   => '🌟',
            'title'   => 'Chuyến đi đã hoàn thành',
            'sub'     => 'Cảm ơn bạn đã chọn TourBook!',
            'bg1'     => '#DBEAFE',
            'bg2'     => '#BFDBFE',
            'border'  => '#93C5FD',
            'text'    => '#1E40AF',
            'message' => 'Cảm ơn bạn đã đồng hành cùng TourBook trong chuyến đi này. Đừng quên để lại đánh giá để giúp cộng đồng nhé!',
        ],
        'cancelled' => [
            'emoji'   => '❌',
            'title'   => ($customerCancelled ?? false) ? 'Đã hủy đặt tour' : 'Đặt chỗ đã bị hủy',
            'sub'     => ($customerCancelled ?? false) ? 'Theo yêu cầu của bạn' : 'Rất tiếc vì sự bất tiện này',
            'bg1'     => '#FEE2E2',
            'bg2'     => '#FECACA',
            'border'  => '#FCA5A5',
            'text'    => '#991B1B',
            'message' => ($customerCancelled ?? false)
                ? 'TourBook đã trả toàn bộ chỗ trong đơn này. Bạn không cần thanh toán tại văn phòng.'
                : 'Đặt chỗ của bạn đã được hủy. Nếu bạn đã thanh toán, chúng tôi sẽ liên hệ về quy trình hoàn tiền trong vòng 3-5 ngày làm việc.',
        ],
        'refunded' => [
            'emoji'   => '💵',
            'title'   => 'Đã hoàn tiền',
            'sub'     => 'Khoản tiền đã được hoàn về tài khoản',
            'bg1'     => '#F5F3FF',
            'bg2'     => '#EDE9FE',
            'border'  => '#C4B5FD',
            'text'    => '#5B21B6',
            'message' => 'Khoản tiền đã được hoàn về tài khoản của bạn. Vui lòng kiểm tra lại sau 1-3 ngày làm việc.',
        ],
        'pending' => [
            'emoji'   => '⏳',
            'title'   => 'Cập nhật đặt chỗ',
            'sub'     => 'Trạng thái đặt chỗ đã thay đổi',
            'bg1'     => '#FEF3C7',
            'bg2'     => '#FDE68A',
            'border'  => '#FCD34D',
            'text'    => '#92400E',
            'message' => 'Trạng thái đặt chỗ của bạn đã được cập nhật. Vui lòng kiểm tra chi tiết bên dưới.',
        ],
    ];
    $c = $config[$booking->status] ?? $config['pending'];
@endphp

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f6f9;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; width:100%; background-color:#ffffff; border-radius:16px; overflow:hidden; box-shadow:0 4px 24px rgba(15,23,42,0.06);">

                {{-- HEADER --}}
                <tr>
                    <td style="background: linear-gradient(135deg, #0194f3 0%, #0084db 100%); padding:28px 32px; text-align:center;">
                        <div style="font-size:18px; font-weight:800; color:#ffffff; letter-spacing:-0.5px;">
                            ✈ TourBook
                        </div>
                    </td>
                </tr>

                {{-- STATUS BANNER --}}
                <tr>
                    <td style="padding:32px 32px 0;">
                        <div style="background: linear-gradient(135deg, {{ $c['bg1'] }} 0%, {{ $c['bg2'] }} 100%); border:1px solid {{ $c['border'] }}; border-radius:12px; padding:24px; text-align:center;">
                            <div style="font-size:42px; line-height:1; margin-bottom:10px;">{{ $c['emoji'] }}</div>
                            <div style="font-size:18px; font-weight:800; color:{{ $c['text'] }}; margin-bottom:4px;">
                                {{ $c['title'] }}
                            </div>
                            <div style="font-size:13px; color:{{ $c['text'] }}; opacity:0.85;">
                                {{ $c['sub'] }}
                            </div>
                        </div>
                    </td>
                </tr>

                {{-- GREETING + MESSAGE --}}
                <tr>
                    <td style="padding:24px 32px 0;">
                        <p style="margin:0 0 10px; font-size:15px; color:#0F172A;">
                            Xin chào <strong>{{ $booking->user->name ?? ($booking->customers->first()->full_name ?? 'Quý khách') }}</strong>,
                        </p>
                        <p style="margin:0; font-size:14px; color:#64748B; line-height:1.7;">
                            {{ $c['message'] }}
                        </p>
                    </td>
                </tr>

                {{-- BOOKING SUMMARY --}}
                <tr>
                    <td style="padding:24px 32px 0;">
                        <div style="background-color:#F8FAFC; border-radius:12px; padding:20px;">
                            <div style="font-size:11px; font-weight:700; color:#0194f3; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px;">
                                📋 Chi tiết đặt chỗ
                            </div>
                            <div style="font-size:16px; font-weight:800; color:#0F172A; margin-bottom:14px;">
                                {{ $booking->tour->title ?? 'Tour' }}
                            </div>
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B; width:140px;">Mã đặt chỗ</td>
                                    <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:700; text-align:right; font-family: 'Courier New', monospace;">{{ $booking->booking_code }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">📍 Điểm đến</td>
                                    <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600; text-align:right;">{{ $booking->tour->destination ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">✈ Khởi hành</td>
                                    <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600; text-align:right;">
                                        {{ \Carbon\Carbon::parse($booking->departure_date ?? $booking->tour->departure_date)->format('d/m/Y') }}
                                    </td>
                                </tr>
                                @if ($booking->return_date)
                                <tr>
                                    <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">Kết thúc</td>
                                    <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600; text-align:right;">
                                        {{ $booking->return_date->format('d/m/Y') }}
                                    </td>
                                </tr>
                                @endif
                                <tr>
                                    <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">👥 Số người</td>
                                    <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600; text-align:right;">{{ $booking->participants }} người</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">💰 Tổng tiền</td>
                                    <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:15px; color:#0194f3; font-weight:800; text-align:right;">{{ number_format($booking->total_price, 0, ',', '.') }}đ</td>
                                </tr>
                            </table>
                        </div>
                    </td>
                </tr>

                {{-- ADMIN NOTE (if cancelled) --}}
                @if(!($customerCancelled ?? false) && $booking->status === 'cancelled' && !empty($booking->notes))
                <tr>
                    <td style="padding:20px 32px 0;">
                        <div style="background-color:#FEE2E2; border-left:4px solid #EF4444; border-radius:8px; padding:14px 16px;">
                            <div style="font-size:12px; font-weight:700; color:#991B1B; margin-bottom:6px;">📝 Lý do từ TourBook</div>
                            <div style="font-size:13px; color:#7F1D1D; line-height:1.6;">{{ $booking->notes }}</div>
                        </div>
                    </td>
                </tr>
                @endif

                {{-- REVIEW CTA (if completed) --}}
                @if($booking->status === 'completed')
                <tr>
                    <td style="padding:24px 32px 0; text-align:center;">
                        <div style="background: linear-gradient(135deg, #FEF3C7 0%, #FDE68A 100%); border:1px solid #FCD34D; border-radius:12px; padding:18px;">
                            <div style="font-size:14px; font-weight:800; color:#92400E; margin-bottom:6px;">⭐ Đánh giá trải nghiệm</div>
                            <div style="font-size:12px; color:#92400E; margin-bottom:12px;">
                                Chia sẻ cảm nhận để giúp cộng đồng chọn tour tốt hơn
                            </div>
                            <a href="{{ config('app.frontend_url') }}/my-bookings" style="display:inline-block; background-color:#F59E0B; color:#ffffff; text-decoration:none; padding:10px 24px; border-radius:999px; font-size:12px; font-weight:700;">
                                Viết đánh giá ngay
                            </a>
                        </div>
                    </td>
                </tr>
                @endif

                {{-- CTA --}}
                <tr>
                    <td style="padding:28px 32px 0; text-align:center;">
                        <a href="{{ config('app.frontend_url') }}/my-bookings" style="display:inline-block; background-color:#FF385C; color:#ffffff; text-decoration:none; padding:14px 32px; border-radius:999px; font-size:14px; font-weight:700; box-shadow:0 4px 12px rgba(255,56,92,0.3);">
                            Xem đặt chỗ của tôi →
                        </a>
                    </td>
                </tr>

                {{-- HELP --}}
                <tr>
                    <td style="padding:32px 32px 0;">
                        <div style="background-color:#F8FAFC; border-radius:12px; padding:18px 20px; text-align:center;">
                            <div style="font-size:13px; color:#64748B; line-height:1.7;">
                                Có câu hỏi? Liên hệ <a href="tel:19001234" style="color:#0194f3; text-decoration:none; font-weight:700;">1900 1234</a> hoặc
                                <a href="mailto:support@tourbook.com" style="color:#0194f3; text-decoration:none; font-weight:700;">support@tourbook.com</a>
                            </div>
                        </div>
                    </td>
                </tr>

                {{-- FOOTER --}}
                <tr>
                    <td style="padding:32px;">
                        <div style="border-top:1px solid #E5E7EB; padding-top:20px; text-align:center;">
                            <div style="font-size:16px; font-weight:800; color:#0194f3; margin-bottom:4px;">✈ TourBook</div>
                            <div style="font-size:11px; color:#94A3B8; line-height:1.6;">
                                © {{ date('Y') }} TourBook. All rights reserved.
                            </div>
                        </div>
                    </td>
                </tr>

            </table>
        </td>
    </tr>
</table>

</body>
</html>
