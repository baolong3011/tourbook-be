<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;background:#f1f5f9;font:15px/1.6 Arial,sans-serif;color:#14233b">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
    <tr><td align="center" style="padding:24px 10px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border-radius:16px;text-align:left">
            <tr><td style="padding:24px">
                <strong style="color:#007acc;font-size:21px">TourBook</strong>
                <h1 style="font-size:23px;line-height:1.3;margin:16px 0">{{ $title }}</h1>
                @if ($greeting)
                    <p>Chào {{ $greeting }},</p>
                @endif
                @foreach ($lines as $line)
                    <p>{{ $line }}</p>
                @endforeach
                <table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f9ff;border-radius:12px;padding:14px;font-size:14px">
                    <tr><td style="padding:4px 0">Mã đặt chỗ</td><td align="right"><strong>{{ $booking->booking_code }}</strong></td></tr>
                    <tr><td style="padding:4px 0">Tour</td><td align="right">{{ $booking->tour?->title }}</td></tr>
                    <tr><td style="padding:4px 0">Khởi hành</td><td align="right">{{ $booking->departure_date?->format('d/m/Y') }}</td></tr>
                    <tr><td style="padding:4px 0">Số khách</td><td align="right">{{ $booking->participants }}</td></tr>
                    @foreach ($rows as $label => $value)
                        <tr><td style="padding:4px 0">{{ $label }}</td><td align="right"><strong>{{ $value }}</strong></td></tr>
                    @endforeach
                </table>
                <p style="margin:20px 0 0"><a href="{{ config('app.frontend_url').$path }}" style="display:inline-block;background:#0071bc;color:#fff;text-decoration:none;font-weight:bold;padding:11px 22px;border-radius:24px">{{ $button }}</a></p>
                @if ($greeting)
                    <p style="border-top:1px solid #e2e8f0;padding-top:16px;margin:24px 0 0;color:#475569;font-size:14px">
                        Khi cần hỗ trợ, hãy cung cấp mã đặt chỗ của bạn.<br>
                        <a href="tel:0358201921" style="color:#0369a1">0358201921</a> ·
                        <a href="mailto:{{ config('mail.from.address') }}" style="color:#0369a1">{{ config('mail.from.address') }}</a>
                    </p>
                @endif
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
