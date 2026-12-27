<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Đã nhận yêu cầu đặt tour - {{ $booking->booking_code }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f6f9; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, Helvetica, sans-serif; color:#0F172A; line-height:1.5; -webkit-text-size-adjust:100%;">

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f6f9;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; width:100%; background-color:#ffffff; border-radius:16px; overflow:hidden; box-shadow:0 4px 24px rgba(15,23,42,0.06);">

                {{-- ========== HEADER ========== --}}
                <tr>
                    <td style="background: linear-gradient(135deg, #0194f3 0%, #0084db 100%); padding:32px 32px 28px; text-align:center;">
                        <div style="font-size:20px; font-weight:800; color:#ffffff; letter-spacing:-0.5px; margin-bottom:6px;">
                            ✈ TourBook
                        </div>
                        <div style="font-size:12px; color:rgba(255,255,255,0.85); font-weight:500;">
                            Khám phá Việt Nam — Trải nghiệm tuyệt vời
                        </div>
                    </td>
                </tr>

                {{-- ========== SUCCESS BANNER ========== --}}
                <tr>
                    <td style="background-color:#ffffff; padding:32px 32px 0;">
                        <div style="background: linear-gradient(135deg, #ECFDF5 0%, #D1FAE5 100%); border:1px solid #A7F3D0; border-radius:12px; padding:20px; text-align:center;">
                            <div style="font-size:36px; line-height:1; margin-bottom:8px;">🎉</div>
                            <div style="font-size:20px; font-weight:800; color:#065F46; margin-bottom:4px;">
                                Đã nhận yêu cầu đặt tour
                            </div>
                            <div style="font-size:13px; color:#047857;">
                                Mã đặt chỗ
                            </div>
                            <div style="font-size:22px; font-weight:800; color:#065F46; letter-spacing:1px; margin-top:4px; font-family: 'Courier New', monospace;">
                                {{ $booking->booking_code }}
                            </div>
                        </div>
                    </td>
                </tr>

                {{-- ========== GREETING ========== --}}
                <tr>
                    <td style="padding:24px 32px 0;">
                        <p style="margin:0 0 8px; font-size:15px; color:#0F172A;">
                            Xin chào <strong>{{ $customers && count($customers) > 0 ? $customers[0]->full_name : ($booking->user->name ?? 'Quý khách') }}</strong>,
                        </p>
                        <p style="margin:0; font-size:14px; color:#64748B; line-height:1.6;">
                            Cảm ơn bạn đã đặt tour tại <strong>TourBook</strong>. Dưới đây là thông tin chi tiết về chuyến đi của bạn.
                            Đơn đang chờ xác nhận. TourBook sẽ gửi email riêng khi nhận thanh toán và khi xác nhận đơn.
                            Vui lòng kiểm tra kỹ và liên hệ với chúng tôi nếu cần điều chỉnh.
                        </p>
                        @if ($booking->payment_hold ?? null)
                            <p style="font-size:14px;color:#92400e;">
                                Vui lòng thanh toán trước <strong>{{ \Carbon\Carbon::parse($booking->payment_hold['expires_at'])->format('H:i:s d/m/Y') }}</strong> (giờ Việt Nam).
                                Quá hạn, hệ thống tự trả chỗ. Nếu đã chuyển khoản, vui lòng liên hệ TourBook để đối soát và không chuyển lại.
                            </p>
                        @endif
                    </td>
                </tr>

                {{-- ========== TOUR INFO CARD ========== --}}
                <tr>
                    <td style="padding:24px 32px 0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC; border-radius:12px; overflow:hidden;">
                            @if($tour->images && count($tour->images) > 0)
                            <tr>
                                <td>
                                    <img src="{{ $tour->images[0] }}" alt="{{ $tour->title }}" style="display:block; width:100%; height:auto; max-height:200px; object-fit:cover;">
                                </td>
                            </tr>
                            @endif
                            <tr>
                                <td style="padding:20px;">
                                    <div style="font-size:11px; font-weight:700; color:#0194f3; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px;">
                                        Chi tiết tour
                                    </div>
                                    <h2 style="margin:0 0 12px; font-size:18px; font-weight:800; color:#0F172A; line-height:1.3;">
                                        {{ $tour->title }}
                                    </h2>

                                    {{-- Info rows --}}
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                        <tr>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B; width:140px;">📍 Điểm đến</td>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600; text-align:right;">{{ $tour->destination }}</td>
                                        </tr>
                                        <tr>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">⏱ Thời gian</td>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600; text-align:right;">{{ $tour->duration }} ngày {{ $tour->duration - 1 }} đêm</td>
                                        </tr>
                                        <tr>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">✈ Khởi hành</td>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600; text-align:right;">
                                                {{ \Carbon\Carbon::parse($booking->departure_date ?? $tour->departure_date)->format('d/m/Y') }}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">🛬 Trở về</td>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600; text-align:right;">
                                                {{ \Carbon\Carbon::parse($booking->return_date ?? $tour->return_date)->format('d/m/Y') }}
                                            </td>
                                        </tr>
                                        @if($hotel)
                                        <tr>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">🏨 Khách sạn</td>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600; text-align:right;">
                                                {{ $hotel->name }}
                                                @if(isset($hotel->rating)) <span style="color:#F59E0B;">{{ str_repeat('★', $hotel->rating) }}</span>@endif
                                            </td>
                                        </tr>
                                        @endif
                                        <tr>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">👥 Số người</td>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600; text-align:right;">{{ $booking->participants }} người</td>
                                        </tr>
                                        <tr>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">⚡ Trạng thái</td>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; text-align:right;">
                                                @php
                                                    $statusMap = [
                                                        'pending'   => ['Chờ xác nhận', '#FEF3C7', '#92400E'],
                                                        'confirmed' => ['Đã xác nhận', '#D1FAE5', '#065F46'],
                                                        'completed' => ['Hoàn thành',   '#DBEAFE', '#1E40AF'],
                                                        'cancelled' => ['Đã hủy',       '#FEE2E2', '#991B1B'],
                                                    ];
                                                    $s = $statusMap[$booking->status] ?? ['—', '#F1F5F9', '#475569'];
                                                @endphp
                                                <span style="display:inline-block; padding:4px 10px; border-radius:999px; font-size:11px; font-weight:700; background-color:{{ $s[1] }}; color:{{ $s[2] }};">
                                                    {{ $s[0] }}
                                                </span>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- ========== PRICING ========== --}}
                <tr>
                    <td style="padding:20px 32px 0;">
                        <div style="background: linear-gradient(135deg, #0194f3 0%, #0084db 100%); border-radius:12px; padding:20px; text-align:center; color:#ffffff;">
                            <div style="font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:1px; opacity:0.85;">Tổng tiền</div>
                            <div style="font-size:30px; font-weight:800; margin:6px 0 4px;">
                                {{ number_format($booking->total_price, 0, ',', '.') }}đ
                            </div>
                            <div style="font-size:12px; opacity:0.9;">Đã bao gồm thuế và phí dịch vụ</div>
                        </div>
                    </td>
                </tr>

                {{-- ========== "ĐÃ BAO GỒM" ========== --}}
                <tr>
                    <td style="padding:24px 32px 0;">
                        <div style="font-size:14px; font-weight:800; color:#0F172A; margin-bottom:12px;">
                            ✓ Đã bao gồm trong tour
                        </div>
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td style="padding:8px 0; font-size:13px; color:#0F172A;">
                                    <span style="display:inline-block; width:24px; height:24px; line-height:24px; background-color:#E5F4FE; color:#0194f3; border-radius:50%; text-align:center; margin-right:10px; font-size:14px;">🚗</span>
                                    Vận chuyển trọn gói (xe / máy bay)
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:8px 0; font-size:13px; color:#0F172A;">
                                    <span style="display:inline-block; width:24px; height:24px; line-height:24px; background-color:#E5F4FE; color:#0194f3; border-radius:50%; text-align:center; margin-right:10px; font-size:14px;">🍽</span>
                                    Bữa ăn theo lịch trình
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:8px 0; font-size:13px; color:#0F172A;">
                                    <span style="display:inline-block; width:24px; height:24px; line-height:24px; background-color:#E5F4FE; color:#0194f3; border-radius:50%; text-align:center; margin-right:10px; font-size:14px;">👨‍💼</span>
                                    Hướng dẫn viên chuyên nghiệp
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:8px 0; font-size:13px; color:#0F172A;">
                                    <span style="display:inline-block; width:24px; height:24px; line-height:24px; background-color:#E5F4FE; color:#0194f3; border-radius:50%; text-align:center; margin-right:10px; font-size:14px;">🛡</span>
                                    Bảo hiểm du lịch
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- ========== CUSTOMER LIST ========== --}}
                @if($customers && count($customers) > 0)
                <tr>
                    <td style="padding:24px 32px 0;">
                        <div style="font-size:14px; font-weight:800; color:#0F172A; margin-bottom:12px;">
                            👥 Danh sách hành khách ({{ count($customers) }}/{{ $booking->participants }})
                        </div>
                        @foreach($customers as $i => $customer)
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC; border-radius:10px; margin-bottom:8px;">
                            <tr>
                                <td style="padding:14px 16px;">
                                    <div style="display:inline-block; background-color:#0194f3; color:#ffffff; font-size:11px; font-weight:700; padding:2px 8px; border-radius:999px; margin-bottom:6px;">
                                        {{ $i === 0 ? 'Người đại diện' : 'Hành khách #'.($i + 1) }}
                                    </div>
                                    <div style="font-size:14px; font-weight:700; color:#0F172A;">{{ $customer->full_name }}</div>
                                    <div style="font-size:12px; color:#64748B; margin-top:4px;">
                                        @if($i === 0)
                                            ✉ {{ $customer->email }}
                                            @if(!empty($customer->phone)) &nbsp;·&nbsp; 📞 {{ $customer->phone }}@endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        </table>
                        @endforeach
                    </td>
                </tr>
                @endif

                {{-- ========== SPECIAL REQUESTS ========== --}}
                @if(!empty($booking->special_requests))
                <tr>
                    <td style="padding:24px 32px 0;">
                        <div style="background-color:#FEF3C7; border-left:4px solid #F59E0B; border-radius:8px; padding:14px 16px;">
                            <div style="font-size:13px; font-weight:700; color:#92400E; margin-bottom:6px;">📝 Yêu cầu đặc biệt</div>
                            <div style="font-size:13px; color:#78350F; line-height:1.6;">{{ $booking->special_requests }}</div>
                        </div>
                    </td>
                </tr>
                @endif

                {{-- ========== CTA BUTTON ========== --}}
                <tr>
                    <td style="padding:32px 32px 0; text-align:center;">
                        <a href="{{ config('app.frontend_url') }}/my-bookings" style="display:inline-block; background-color:#FF385C; color:#ffffff; text-decoration:none; padding:14px 36px; border-radius:999px; font-size:14px; font-weight:700; box-shadow:0 4px 12px rgba(255,56,92,0.3);">
                            Xem chi tiết đặt chỗ →
                        </a>
                        <div style="margin-top:10px; font-size:11px; color:#94A3B8;">
                            Hoặc truy cập <a href="{{ config('app.frontend_url') }}" style="color:#0194f3; text-decoration:none;">TourBook</a>
                        </div>
                    </td>
                </tr>

                {{-- ========== HELP SECTION ========== --}}
                <tr>
                    <td style="padding:32px 32px 0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC; border-radius:12px;">
                            <tr>
                                <td style="padding:20px;">
                                    <div style="font-size:14px; font-weight:800; color:#0F172A; margin-bottom:8px;">📞 Cần hỗ trợ?</div>
                                    <div style="font-size:13px; color:#64748B; line-height:1.7;">
                                        Điện thoại: <a href="tel:0358201921" style="color:#0194f3; text-decoration:none; font-weight:700;">0358201921</a><br>
                                        Email: <a href="mailto:{{ config('mail.from.address') }}" style="color:#0194f3; text-decoration:none; font-weight:700;">{{ config('mail.from.address') }}</a><br>
                                        Văn phòng: <a href="https://maps.app.goo.gl/2ADKEqVpjCG7Qt3A7" style="color:#0194f3; text-decoration:none;">470 Trần Đại Nghĩa, phường Ngũ Hành Sơn, thành phố Đà Nẵng</a>
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- ========== FOOTER ========== --}}
                <tr>
                    <td style="padding:32px;">
                        <div style="border-top:1px solid #E5E7EB; padding-top:20px; text-align:center;">
                            <div style="font-size:16px; font-weight:800; color:#0194f3; margin-bottom:4px;">✈ TourBook</div>
                            <div style="font-size:11px; color:#94A3B8; line-height:1.6;">
                                © {{ date('Y') }} TourBook. All rights reserved.<br>
                                Bạn nhận được email này vì đã đặt tour tại TourBook.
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
