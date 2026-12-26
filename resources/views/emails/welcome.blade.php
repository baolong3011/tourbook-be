<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Chào mừng đến với TourBook!</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f6f9; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, Helvetica, sans-serif; color:#0F172A; line-height:1.5;">

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f6f9;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; width:100%; background-color:#ffffff; border-radius:16px; overflow:hidden; box-shadow:0 4px 24px rgba(15,23,42,0.06);">

                {{-- HEADER WITH HERO --}}
                <tr>
                    <td style="background: linear-gradient(135deg, #0194f3 0%, #0084db 50%, #FF385C 130%); padding:40px 32px; text-align:center;">
                        <div style="font-size:48px; line-height:1; margin-bottom:12px;">🎊</div>
                        <div style="font-size:24px; font-weight:800; color:#ffffff; margin-bottom:6px;">
                            Chào mừng đến với TourBook!
                        </div>
                        <div style="font-size:13px; color:rgba(255,255,255,0.9);">
                            Hành trình khám phá Việt Nam bắt đầu từ đây ✈
                        </div>
                    </td>
                </tr>

                {{-- GREETING --}}
                <tr>
                    <td style="padding:32px 32px 0;">
                        <p style="margin:0 0 12px; font-size:16px; color:#0F172A;">
                            Xin chào <strong>{{ $user->name ?? 'bạn' }}</strong> 👋
                        </p>
                        <p style="margin:0; font-size:14px; color:#64748B; line-height:1.7;">
                            Cảm ơn bạn đã đăng ký tài khoản tại TourBook — nền tảng đặt tour du lịch hàng đầu Việt Nam.
                            Chúng tôi rất vui khi được đồng hành cùng bạn trong những chuyến đi sắp tới!
                        </p>
                    </td>
                </tr>

                {{-- ACCOUNT INFO --}}
                <tr>
                    <td style="padding:20px 32px 0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC; border-radius:12px;">
                            <tr>
                                <td style="padding:18px 20px;">
                                    <div style="font-size:11px; font-weight:700; color:#0194f3; text-transform:uppercase; letter-spacing:1px; margin-bottom:8px;">
                                        🔐 Thông tin tài khoản
                                    </div>
                                    <div style="font-size:13px; color:#64748B; margin-bottom:4px;">Email đăng nhập:</div>
                                    <div style="font-size:14px; font-weight:700; color:#0F172A;">{{ $user->email ?? '—' }}</div>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- FEATURES --}}
                <tr>
                    <td style="padding:28px 32px 0;">
                        <div style="font-size:14px; font-weight:800; color:#0F172A; margin-bottom:14px;">
                            ✨ Bạn có thể làm gì với TourBook?
                        </div>

                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td style="padding:6px 0;">
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC; border-radius:10px;">
                                        <tr>
                                            <td width="56" style="padding:14px 0 14px 16px; vertical-align:top;">
                                                <div style="width:40px; height:40px; line-height:40px; border-radius:10px; background-color:#E5F4FE; color:#0194f3; font-size:20px; text-align:center;">🔍</div>
                                            </td>
                                            <td style="padding:14px 16px 14px 12px; vertical-align:top;">
                                                <div style="font-size:14px; font-weight:700; color:#0F172A;">Khám phá 100+ tour</div>
                                                <div style="font-size:12px; color:#64748B; margin-top:2px;">Tour biển đảo, núi rừng, văn hóa, ẩm thực... khắp Việt Nam</div>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:6px 0;">
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC; border-radius:10px;">
                                        <tr>
                                            <td width="56" style="padding:14px 0 14px 16px; vertical-align:top;">
                                                <div style="width:40px; height:40px; line-height:40px; border-radius:10px; background-color:#FFEBEF; color:#FF385C; font-size:20px; text-align:center;">❤</div>
                                            </td>
                                            <td style="padding:14px 16px 14px 12px; vertical-align:top;">
                                                <div style="font-size:14px; font-weight:700; color:#0F172A;">Lưu tour yêu thích</div>
                                                <div style="font-size:12px; color:#64748B; margin-top:2px;">Đánh dấu các tour để quay lại sau khi đã sẵn sàng</div>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:6px 0;">
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC; border-radius:10px;">
                                        <tr>
                                            <td width="56" style="padding:14px 0 14px 16px; vertical-align:top;">
                                                <div style="width:40px; height:40px; line-height:40px; border-radius:10px; background-color:#D1FAE5; color:#059669; font-size:20px; text-align:center;">📱</div>
                                            </td>
                                            <td style="padding:14px 16px 14px 12px; vertical-align:top;">
                                                <div style="font-size:14px; font-weight:700; color:#0F172A;">Đặt tour dễ dàng</div>
                                                <div style="font-size:12px; color:#64748B; margin-top:2px;">Chọn tour, thanh toán linh hoạt, xác nhận trong 24h</div>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:6px 0;">
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC; border-radius:10px;">
                                        <tr>
                                            <td width="56" style="padding:14px 0 14px 16px; vertical-align:top;">
                                                <div style="width:40px; height:40px; line-height:40px; border-radius:10px; background-color:#FEF3C7; color:#D97706; font-size:20px; text-align:center;">⭐</div>
                                            </td>
                                            <td style="padding:14px 16px 14px 12px; vertical-align:top;">
                                                <div style="font-size:14px; font-weight:700; color:#0F172A;">Đánh giá & chia sẻ</div>
                                                <div style="font-size:12px; color:#64748B; margin-top:2px;">Chia sẻ trải nghiệm để giúp cộng đồng chọn tour tốt hơn</div>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- CTA --}}
                <tr>
                    <td style="padding:32px 32px 0; text-align:center;">
                        <a href="{{ config('app.frontend_url') }}/tours" style="display:inline-block; background-color:#FF385C; color:#ffffff; text-decoration:none; padding:14px 36px; border-radius:999px; font-size:14px; font-weight:700; box-shadow:0 4px 12px rgba(255,56,92,0.3);">
                            Khám phá tour ngay →
                        </a>
                        <div style="margin-top:10px; font-size:12px; color:#94A3B8;">
                            Hoặc <a href="{{ config('app.frontend_url') }}" style="color:#0194f3; text-decoration:none;">về trang chủ</a>
                        </div>
                    </td>
                </tr>

                {{-- PROMO --}}
                <tr>
                    <td style="padding:28px 32px 0;">
                        <div style="background: linear-gradient(135deg, #FFF7ED 0%, #FFEDD5 100%); border:1px solid #FED7AA; border-radius:12px; padding:18px 20px; text-align:center;">
                            <div style="font-size:24px; margin-bottom:6px;">🎁</div>
                            <div style="font-size:14px; font-weight:800; color:#9A3412; margin-bottom:4px;">
                                Ưu đãi cho thành viên mới
                            </div>
                            <div style="font-size:12px; color:#9A3412; line-height:1.5;">
                                Giảm <strong>10%</strong> cho lần đặt tour đầu tiên với mã <strong style="background:#FED7AA; padding:2px 8px; border-radius:4px; font-family: monospace;">WELCOME10</strong>
                            </div>
                        </div>
                    </td>
                </tr>

                {{-- FOOTER --}}
                <tr>
                    <td style="padding:32px;">
                        <div style="border-top:1px solid #E5E7EB; padding-top:20px; text-align:center;">
                            <div style="font-size:13px; font-weight:700; color:#0F172A; margin-bottom:6px;">Cần hỗ trợ?</div>
                            <div style="font-size:12px; color:#64748B; line-height:1.7;">
                                Hotline: <a href="tel:19001234" style="color:#0194f3; text-decoration:none; font-weight:700;">1900 1234</a> ·
                                Email: <a href="mailto:support@tourbook.com" style="color:#0194f3; text-decoration:none; font-weight:700;">support@tourbook.com</a>
                            </div>
                            <div style="font-size:11px; color:#94A3B8; margin-top:14px; line-height:1.6;">
                                © {{ date('Y') }} TourBook. All rights reserved.<br>
                                Bạn nhận được email này vì đã đăng ký tài khoản tại TourBook.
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
