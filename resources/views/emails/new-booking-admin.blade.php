<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>[Booking mới] {{ $booking->booking_code }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f6f9; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, Helvetica, sans-serif; color:#0F172A; line-height:1.5;">

@php
    $customer = $booking->customers->first() ?? null;
    $initial = strtoupper(mb_substr($customer->full_name ?? ($booking->user->name ?? '?'), 0, 1));
@endphp

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f6f9;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; width:100%; background-color:#ffffff; border-radius:16px; overflow:hidden; box-shadow:0 4px 24px rgba(15,23,42,0.06);">

                {{-- HEADER --}}
                <tr>
                    <td style="background: linear-gradient(135deg, #FF385C 0%, #E6304F 100%); padding:24px 32px; text-align:center;">
                        <div style="font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:2px; color:rgba(255,255,255,0.85); margin-bottom:6px;">
                            🔔 TourBook Admin
                        </div>
                        <div style="font-size:20px; font-weight:800; color:#ffffff;">
                            Có đặt chỗ mới cần xử lý!
                        </div>
                    </td>
                </tr>

                {{-- BOOKING CODE --}}
                <tr>
                    <td style="padding:24px 32px 0;">
                        <div style="background-color:#FFF1F4; border:1px dashed #FCA5A5; border-radius:10px; padding:14px; text-align:center;">
                            <div style="font-size:11px; color:#64748B; font-weight:600;">Mã đặt chỗ</div>
                            <div style="font-size:20px; font-weight:800; color:#FF385C; letter-spacing:1px; font-family: 'Courier New', monospace; margin-top:2px;">
                                {{ $booking->booking_code }}
                            </div>
                            <div style="font-size:11px; color:#94A3B8; margin-top:6px;">
                                ⏰ Đặt lúc {{ \Carbon\Carbon::parse($booking->booking_date ?? $booking->created_at)->format('H:i d/m/Y') }}
                            </div>
                        </div>
                    </td>
                </tr>

                {{-- CUSTOMER + TOUR INFO (2 cols) --}}
                <tr>
                    <td style="padding:20px 32px 0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                {{-- Customer --}}
                                <td width="50%" style="vertical-align:top; padding-right:6px;">
                                    <div style="background-color:#F8FAFC; border-radius:10px; padding:16px; min-height:140px;">
                                        <div style="font-size:10px; font-weight:700; color:#64748B; text-transform:uppercase; letter-spacing:1px; margin-bottom:8px;">
                                            👤 Khách hàng
                                        </div>
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                            <tr>
                                                <td width="40" style="vertical-align:top;">
                                                    <div style="width:32px; height:32px; line-height:32px; border-radius:50%; background: linear-gradient(135deg, #0194f3, #0084db); color:#ffffff; font-size:14px; font-weight:800; text-align:center;">{{ $initial }}</div>
                                                </td>
                                                <td style="vertical-align:top; padding-left:8px;">
                                                    <div style="font-size:13px; font-weight:700; color:#0F172A;">{{ $customer->full_name ?? ($booking->user->name ?? '—') }}</div>
                                                    <div style="font-size:11px; color:#64748B; margin-top:2px; word-break:break-all;">{{ $customer->email ?? ($booking->user->email ?? '—') }}</div>
                                                    @if(!empty($customer->phone))
                                                    <div style="font-size:11px; color:#64748B; margin-top:2px;">📞 {{ $customer->phone }}</div>
                                                    @endif
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                </td>
                                {{-- Tour --}}
                                <td width="50%" style="vertical-align:top; padding-left:6px;">
                                    <div style="background-color:#F8FAFC; border-radius:10px; padding:16px; min-height:140px;">
                                        <div style="font-size:10px; font-weight:700; color:#64748B; text-transform:uppercase; letter-spacing:1px; margin-bottom:8px;">
                                            ✈ Tour
                                        </div>
                                        <div style="font-size:13px; font-weight:700; color:#0F172A; line-height:1.4;">{{ $booking->tour->title ?? '—' }}</div>
                                        <div style="font-size:11px; color:#64748B; margin-top:6px;">📍 {{ $booking->tour->destination ?? '—' }}</div>
                                        <div style="font-size:11px; color:#64748B; margin-top:2px;">
                                            📅 {{ \Carbon\Carbon::parse($booking->departure_date ?? $booking->tour->departure_date)->format('d/m/Y') }}
                                            @if ($booking->return_date)
                                                – {{ $booking->return_date->format('d/m/Y') }}
                                            @endif
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- KEY METRICS (3 boxes) --}}
                <tr>
                    <td style="padding:20px 32px 0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td width="33.33%" style="padding:4px;">
                                    <div style="background-color:#E5F4FE; border-radius:10px; padding:14px; text-align:center;">
                                        <div style="font-size:10px; color:#0194f3; font-weight:700; text-transform:uppercase; letter-spacing:1px;">Số người</div>
                                        <div style="font-size:20px; font-weight:800; color:#0194f3; margin-top:4px;">{{ $booking->participants }}</div>
                                    </div>
                                </td>
                                <td width="33.33%" style="padding:4px;">
                                    <div style="background-color:#D1FAE5; border-radius:10px; padding:14px; text-align:center;">
                                        <div style="font-size:10px; color:#059669; font-weight:700; text-transform:uppercase; letter-spacing:1px;">Tổng tiền</div>
                                        <div style="font-size:14px; font-weight:800; color:#059669; margin-top:4px; line-height:1.2;">{{ number_format($booking->total_price / 1000000, 1) }}tr</div>
                                    </div>
                                </td>
                                <td width="33.33%" style="padding:4px;">
                                    <div style="background-color:#FEF3C7; border-radius:10px; padding:14px; text-align:center;">
                                        <div style="font-size:10px; color:#92400E; font-weight:700; text-transform:uppercase; letter-spacing:1px;">Trạng thái</div>
                                        <div style="font-size:12px; font-weight:800; color:#92400E; margin-top:4px;">Chờ duyệt</div>
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- HOTEL + SPECIAL REQUEST --}}
                @if(!empty($booking->selectedHotel) || !empty($booking->special_requests))
                <tr>
                    <td style="padding:20px 32px 0;">
                        @if(!empty($booking->selectedHotel))
                        <div style="background-color:#F8FAFC; border-radius:8px; padding:12px 14px; margin-bottom:8px;">
                            <span style="font-size:11px; color:#64748B; font-weight:600;">🏨 Khách sạn:</span>
                            <span style="font-size:13px; color:#0F172A; font-weight:600; margin-left:6px;">{{ $booking->selectedHotel->name }}</span>
                        </div>
                        @endif

                        @if(!empty($booking->special_requests))
                        <div style="background-color:#FEF3C7; border-left:4px solid #F59E0B; border-radius:8px; padding:12px 14px;">
                            <div style="font-size:11px; font-weight:700; color:#92400E; margin-bottom:4px;">📝 Yêu cầu đặc biệt</div>
                            <div style="font-size:12px; color:#78350F; line-height:1.5;">{{ $booking->special_requests }}</div>
                        </div>
                        @endif
                    </td>
                </tr>
                @endif

                {{-- CTA --}}
                <tr>
                    <td style="padding:28px 32px 0; text-align:center;">
                        <a href="{{ config('app.frontend_url') }}/admin/bookings" style="display:inline-block; background-color:#0194f3; color:#ffffff; text-decoration:none; padding:14px 32px; border-radius:999px; font-size:14px; font-weight:700; box-shadow:0 4px 12px rgba(1,148,243,0.3);">
                            Vào admin xử lý ngay →
                        </a>
                    </td>
                </tr>

                {{-- FOOTER --}}
                <tr>
                    <td style="padding:32px;">
                        <div style="border-top:1px solid #E5E7EB; padding-top:20px; text-align:center;">
                            <div style="font-size:11px; color:#94A3B8; line-height:1.6;">
                                Thông báo tự động từ TourBook Admin<br>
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
