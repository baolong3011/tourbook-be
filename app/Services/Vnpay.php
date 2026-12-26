<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\VnpayAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class Vnpay
{
    // Dedicated sandbox integration. Never send a test transaction to the live gateway.
    private const GATEWAY = 'https://sandbox.vnpaytest.vn/paymentv2/vpcpay.html';

    public static function configured(): bool
    {
        return filled(config('services.vnpay.tmn_code')) && filled(config('services.vnpay.hash_secret'));
    }

    // Closing checkout must not disable IPNs or lookups for existing payments.
    public static function checkoutEnabled(): bool
    {
        return config('services.vnpay.enabled') === true && self::configured();
    }

    public static function amount(Booking $booking): int
    {
        // Eloquent casts total_price to a decimal string with exactly two digits.
        return (int) str_replace('.', '', $booking->total_price);
    }

    public static function query(array $params): string
    {
        ksort($params, SORT_STRING);
        return http_build_query($params, '', '&', PHP_QUERY_RFC1738);
    }

    public static function sign(string $query): string
    {
        return hash_hmac('sha512', $query, config('services.vnpay.hash_secret'));
    }

    // Caller holds the tour and booking locks. Resuming an unexpired checkout uses the same URL.
    public static function start(Booking $booking, Request $request): VnpayAttempt
    {
        if (!self::checkoutEnabled()) {
            throw new \LogicException('VNPAY checkout is disabled.');
        }
        $latest = $booking->latestAttempt()->first();
        if ($latest?->active()) {
            return $latest;
        }
        if ($latest?->state === 'pending') {
            $latest->update(['state' => 'expired']);
        }
        $ip = $request->ip();
        if (getenv('TOURBOOK_TUNNEL_KEY') && filter_var($request->header('X-TourBook-IP'), FILTER_VALIDATE_IP)) {
            $ip = $request->header('X-TourBook-IP');
        }
        $attempt = $booking->attempts()->create([
            'reference' => $booking->booking_code.($latest ? 'R'.strtoupper(Str::random(10)) : ''),
            'amount' => self::amount($booking), 'client_ip' => $ip ?: '127.0.0.1',
            'expires_at' => now()->addMinutes(15), 'state' => 'pending',
        ]);
        $booking->update(['payment_status' => 'pending', 'payment_reference' => null]);
        return $attempt;
    }

    public static function checkout(VnpayAttempt $attempt): array
    {
        $query = self::query([
            'vnp_Version' => '2.1.0', 'vnp_Command' => 'pay',
            'vnp_TmnCode' => config('services.vnpay.tmn_code'),
            'vnp_Locale' => 'vn', 'vnp_CurrCode' => 'VND',
            'vnp_TxnRef' => $attempt->reference,
            'vnp_OrderInfo' => 'TourBook thanh toan tour '.$attempt->reference,
            'vnp_OrderType' => 'other', 'vnp_Amount' => $attempt->amount,
            // This sandbox merchant returns 76 when a bank is forced.
            // Leave vnp_BankCode out so the customer can select VNPAY QR on the hosted page.
            'vnp_ReturnUrl' => config('app.frontend_url').'/payment/result',
            'vnp_IpAddr' => $attempt->client_ip,
            'vnp_CreateDate' => $attempt->created_at->format('YmdHis'),
            'vnp_ExpireDate' => $attempt->expires_at->format('YmdHis'),
        ]);
        return [
            'url' => self::GATEWAY.'?'.$query.'&vnp_SecureHash='.self::sign($query),
            'reference' => $attempt->reference, 'expires_at' => $attempt->expires_at->toIso8601String(),
        ];
    }
}
