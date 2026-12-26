<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Liên hệ mới từ {{ $name ?? 'khách' }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f6f9; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, Helvetica, sans-serif; color:#0F172A; line-height:1.5;">

@php
    $isUrgent = str_contains(strtolower($subject ?? ''), 'urgent')
        || str_contains(strtolower($subject ?? ''), 'khẩn')
        || str_contains(strtolower($contactMessage ?? ''), 'urgent')
        || str_contains(strtolower($contactMessage ?? ''), 'gấp');
    $initial = strtoupper(mb_substr(trim($name ?? '?'), 0, 1));
@endphp

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f6f9;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; width:100%; background-color:#ffffff; border-radius:16px; overflow:hidden; box-shadow:0 4px 24px rgba(15,23,42,0.06);">

                {{-- HEADER --}}
                <tr>
                    <td style="background: linear-gradient(135deg, #0194f3 0%, #0084db 100%); padding:28px 32px; text-align:center;">
                        <div style="font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:2px; color:rgba(255,255,255,0.85); margin-bottom:6px;">
                            📧 TourBook Admin
                        </div>
                        <div style="font-size:20px; font-weight:800; color:#ffffff;">
                            Liên hệ mới từ khách hàng
                        </div>
                    </td>
                </tr>

                @if($isUrgent)
                <tr>
                    <td style="padding:0 32px;">
                        <div style="background-color:#FEE2E2; border:1px solid #FCA5A5; border-radius:8px; padding:12px 14px; margin-top:20px;">
                            <div style="font-size:13px; font-weight:700; color:#991B1B;">
                                ⚠ Tin nhắn KHẨN CẤP — Vui lòng phản hồi sớm nhất có thể!
                            </div>
                        </div>
                    </td>
                </tr>
                @endif

                {{-- CUSTOMER INFO CARD --}}
                <tr>
                    <td style="padding:24px 32px 0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC; border-radius:12px;">
                            <tr>
                                <td style="padding:20px;">
                                    {{-- Avatar + name --}}
                                    <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                        <tr>
                                            <td width="56" style="vertical-align:middle;">
                                                <div style="width:48px; height:48px; line-height:48px; border-radius:50%; background: linear-gradient(135deg, #0194f3, #0084db); color:#ffffff; font-size:20px; font-weight:800; text-align:center;">
                                                    {{ $initial }}
                                                </div>
                                            </td>
                                            <td style="vertical-align:middle; padding-left:12px;">
                                                <div style="font-size:16px; font-weight:800; color:#0F172A;">{{ $name ?? 'Khách (không tên)' }}</div>
                                                <div style="font-size:12px; color:#64748B; margin-top:2px;">{{ $email ?? 'N/A' }}</div>
                                            </td>
                                        </tr>
                                    </table>

                                    {{-- Info rows --}}
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:16px;">
                                        <tr>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B; width:120px;">📞 Điện thoại</td>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600;">{{ $phone ?? '—' }}</td>
                                        </tr>
                                        <tr>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">📌 Chủ đề</td>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600;">{{ $subject ?? '—' }}</td>
                                        </tr>
                                        <tr>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#64748B;">🕐 Thời gian</td>
                                            <td style="padding:8px 0; border-top:1px solid #E5E7EB; font-size:13px; color:#0F172A; font-weight:600;">{{ $created_at ?? now()->format('d/m/Y H:i') }}</td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- MESSAGE BOX --}}
                <tr>
                    <td style="padding:20px 32px 0;">
                        <div style="font-size:11px; font-weight:700; color:#0194f3; text-transform:uppercase; letter-spacing:1px; margin-bottom:8px;">
                            💬 Nội dung tin nhắn
                        </div>
                        <div style="background-color:#ffffff; border:1px solid #E5E7EB; border-left:4px solid #0194f3; border-radius:10px; padding:18px 20px; font-size:14px; color:#334155; line-height:1.7; white-space:pre-wrap;">{{ $contactMessage ?? '(Không có nội dung)' }}</div>
                    </td>
                </tr>

                {{-- ACTION BUTTONS --}}
                <tr>
                    <td style="padding:28px 32px 0; text-align:center;">
                        <a href="mailto:{{ $email ?? '' }}?subject=Re:%20{{ urlencode($subject ?? '') }}" style="display:inline-block; background-color:#FF385C; color:#ffffff; text-decoration:none; padding:12px 28px; border-radius:999px; font-size:13px; font-weight:700; margin:4px; box-shadow:0 4px 12px rgba(255,56,92,0.3);">
                            ✉ Trả lời ngay
                        </a>
                        @if(!empty($phone))
                        <a href="tel:{{ $phone }}" style="display:inline-block; background-color:#F1F5F9; color:#0F172A; text-decoration:none; padding:12px 28px; border-radius:999px; font-size:13px; font-weight:700; margin:4px;">
                            📞 Gọi điện
                        </a>
                        @endif
                    </td>
                </tr>

                {{-- FOOTER --}}
                <tr>
                    <td style="padding:32px;">
                        <div style="border-top:1px solid #E5E7EB; padding-top:20px; text-align:center;">
                            <div style="font-size:11px; color:#94A3B8; line-height:1.6;">
                                Email tự động từ hệ thống TourBook Admin<br>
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
