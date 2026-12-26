<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>{{ $title ?? 'Newsletter TourBook' }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f6f9; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, Helvetica, sans-serif; color:#0F172A; line-height:1.5;">

{{--
   Newsletter template — shell sẵn sàng dùng

   Biến truyền vào:
   - $title           (string)  — Tiêu đề newsletter
   - $heroImage       (string)  — URL ảnh hero (optional)
   - $intro           (string)  — Lời mở đầu
   - $tours           (array)   — Mảng tour nổi bật [{title, image, destination, base_price, duration, slug/id}]
   - $promoCode       (string)  — Mã giảm giá (optional)
   - $promoDesc       (string)  — Mô tả mã giảm giá (optional)
   - $userEmail       (string)  — Email người nhận (cho unsubscribe link)
--}}

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f6f9;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; width:100%; background-color:#ffffff; border-radius:16px; overflow:hidden; box-shadow:0 4px 24px rgba(15,23,42,0.06);">

                {{-- HEADER --}}
                <tr>
                    <td style="background: linear-gradient(135deg, #0194f3 0%, #0084db 100%); padding:24px 32px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td>
                                    <div style="font-size:18px; font-weight:800; color:#ffffff; letter-spacing:-0.5px;">
                                        ✈ TourBook
                                    </div>
                                </td>
                                <td align="right">
                                    <div style="font-size:11px; color:rgba(255,255,255,0.85); font-weight:600;">
                                        {{ \Carbon\Carbon::now()->locale('vi')->isoFormat('MMMM YYYY') }}
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- HERO IMAGE (optional) --}}
                @if(!empty($heroImage))
                <tr>
                    <td>
                        <img src="{{ $heroImage }}" alt="{{ $title ?? 'Newsletter' }}" style="display:block; width:100%; max-height:280px; object-fit:cover;">
                    </td>
                </tr>
                @endif

                {{-- TITLE + INTRO --}}
                <tr>
                    <td style="padding:32px 32px 0;">
                        <h1 style="margin:0 0 12px; font-size:24px; font-weight:800; color:#0F172A; line-height:1.3;">
                            {{ $title ?? 'Khám phá những chuyến đi mới nhất' }}
                        </h1>
                        <p style="margin:0; font-size:14px; color:#64748B; line-height:1.7;">
                            {{ $intro ?? 'Mỗi tháng, TourBook tổng hợp những tour hot nhất, ưu đãi đặc biệt và những câu chuyện du lịch tuyệt vời để gửi đến bạn.' }}
                        </p>
                    </td>
                </tr>

                {{-- FEATURED TOURS --}}
                @if(!empty($tours) && count($tours) > 0)
                <tr>
                    <td style="padding:28px 32px 0;">
                        <div style="font-size:11px; font-weight:700; color:#0194f3; text-transform:uppercase; letter-spacing:1px; margin-bottom:14px;">
                            🔥 Tour nổi bật tháng này
                        </div>

                        @foreach($tours as $tour)
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:14px; background-color:#F8FAFC; border-radius:12px; overflow:hidden;">
                            @if(!empty($tour['image']))
                            <tr>
                                <td>
                                    <img src="{{ $tour['image'] }}" alt="{{ $tour['title'] ?? '' }}" style="display:block; width:100%; height:auto; max-height:180px; object-fit:cover;">
                                </td>
                            </tr>
                            @endif
                            <tr>
                                <td style="padding:16px 18px;">
                                    <div style="font-size:14px; font-weight:800; color:#0F172A; line-height:1.4; margin-bottom:6px;">
                                        {{ $tour['title'] ?? 'Tour' }}
                                    </div>
                                    <div style="font-size:12px; color:#64748B; margin-bottom:10px;">
                                        📍 {{ $tour['destination'] ?? '' }}
                                        @if(!empty($tour['duration'])) &nbsp;·&nbsp; ⏱ {{ $tour['duration'] }} ngày @endif
                                    </div>

                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                        <tr>
                                            <td>
                                                @if(!empty($tour['base_price']))
                                                <div style="font-size:11px; color:#94A3B8;">Chỉ từ</div>
                                                <div style="font-size:16px; font-weight:800; color:#0194f3;">{{ number_format($tour['base_price'], 0, ',', '.') }}đ</div>
                                                @endif
                                            </td>
                                            <td align="right">
                                                <a href="{{ $tour['url'] ?? (config('app.frontend_url') . '/tours/' . ($tour['id'] ?? '')) }}" style="display:inline-block; background-color:#FF385C; color:#ffffff; text-decoration:none; padding:8px 18px; border-radius:999px; font-size:12px; font-weight:700;">
                                                    Xem tour →
                                                </a>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>
                        @endforeach
                    </td>
                </tr>
                @endif

                {{-- PROMO CODE --}}
                @if(!empty($promoCode))
                <tr>
                    <td style="padding:20px 32px 0;">
                        <div style="background: linear-gradient(135deg, #FF385C 0%, #E6304F 100%); border-radius:12px; padding:24px; text-align:center; color:#ffffff;">
                            <div style="font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:2px; opacity:0.85; margin-bottom:6px;">
                                🎁 Mã giảm giá
                            </div>
                            <div style="font-size:14px; opacity:0.9; margin-bottom:12px;">
                                {{ $promoDesc ?? 'Áp dụng cho đặt tour trong tháng này' }}
                            </div>
                            <div style="display:inline-block; background-color:rgba(255,255,255,0.2); border:2px dashed rgba(255,255,255,0.6); border-radius:10px; padding:10px 24px; font-family:'Courier New', monospace; font-size:22px; font-weight:800; letter-spacing:2px;">
                                {{ $promoCode }}
                            </div>
                        </div>
                    </td>
                </tr>
                @endif

                {{-- BROWSE ALL CTA --}}
                <tr>
                    <td style="padding:28px 32px 0; text-align:center;">
                        <a href="{{ config('app.frontend_url') }}/tours" style="display:inline-block; background-color:#0194f3; color:#ffffff; text-decoration:none; padding:14px 32px; border-radius:999px; font-size:14px; font-weight:700; box-shadow:0 4px 12px rgba(1,148,243,0.3);">
                            Xem tất cả tour →
                        </a>
                    </td>
                </tr>

                {{-- SOCIAL --}}
                <tr>
                    <td style="padding:32px 32px 0; text-align:center;">
                        <div style="font-size:13px; font-weight:700; color:#0F172A; margin-bottom:10px;">Theo dõi chúng tôi</div>
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center">
                            <tr>
                                <td style="padding:0 4px;">
                                    <a href="#" style="display:inline-block; width:36px; height:36px; line-height:36px; border-radius:50%; background-color:#1877F2; color:#ffffff; text-align:center; text-decoration:none; font-size:14px; font-weight:800;">f</a>
                                </td>
                                <td style="padding:0 4px;">
                                    <a href="#" style="display:inline-block; width:36px; height:36px; line-height:36px; border-radius:50%; background: linear-gradient(135deg, #E1306C, #F77737); color:#ffffff; text-align:center; text-decoration:none; font-size:14px; font-weight:800;">IG</a>
                                </td>
                                <td style="padding:0 4px;">
                                    <a href="#" style="display:inline-block; width:36px; height:36px; line-height:36px; border-radius:50%; background-color:#FF0000; color:#ffffff; text-align:center; text-decoration:none; font-size:14px; font-weight:800;">YT</a>
                                </td>
                                <td style="padding:0 4px;">
                                    <a href="#" style="display:inline-block; width:36px; height:36px; line-height:36px; border-radius:50%; background-color:#000000; color:#ffffff; text-align:center; text-decoration:none; font-size:14px; font-weight:800;">TT</a>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- FOOTER --}}
                <tr>
                    <td style="padding:32px;">
                        <div style="border-top:1px solid #E5E7EB; padding-top:20px; text-align:center;">
                            <div style="font-size:13px; font-weight:800; color:#0194f3; margin-bottom:6px;">✈ TourBook</div>
                            <div style="font-size:11px; color:#94A3B8; line-height:1.7;">
                                Hotline: <a href="tel:19001234" style="color:#0194f3; text-decoration:none; font-weight:700;">1900 1234</a> ·
                                Email: <a href="mailto:support@tourbook.com" style="color:#0194f3; text-decoration:none; font-weight:700;">support@tourbook.com</a><br>
                                123 Nguyễn Huệ, Q.1, TP.HCM<br>
                                <br>
                                © {{ date('Y') }} TourBook. All rights reserved.<br>
                                <br>
                                Bạn nhận được email này vì đã đăng ký nhận tin từ TourBook.<br>
                                <a href="{{ config('app.frontend_url') }}/unsubscribe?email={{ urlencode($userEmail ?? '') }}" style="color:#94A3B8; text-decoration:underline;">Hủy đăng ký</a>
                                ·
                                <a href="{{ config('app.frontend_url') }}/settings" style="color:#94A3B8; text-decoration:underline;">Cài đặt email</a>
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
