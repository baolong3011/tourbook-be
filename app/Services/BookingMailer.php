<?php

namespace App\Services;

use App\Models\Booking;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Throwable;

use function Illuminate\Support\defer;

final class BookingMailer
{
    // Runs after the response. The saved booking is the source of truth, so a mail failure is only logged.
    public static function toCustomer(Booking $booking, string $event, Mailable $mail): void
    {
        self::later($booking->id, $event, self::recipient($booking), $mail);
    }

    public static function toAdmin(Booking $booking, string $event, Mailable $mail): void
    {
        self::later($booking->id, $event, config('app.admin_email'), $mail);
    }

    // The first passenger is the contact for the whole reservation.
    private static function recipient(Booking $booking): ?string
    {
        return trim((string) $booking->customers->first()?->email) ?: $booking->user?->email;
    }

    private static function later(int $id, string $event, ?string $to, Mailable $mail): void
    {
        $context = ['booking_id' => $id, 'event' => $event];
        if (!$to) {
            logger()->warning('Booking email has no recipient', $context);
            return;
        }
        defer(static function () use ($context, $to, $mail) {
            try {
                Mail::to($to)->send($mail);
                logger()->info('Booking email sent', $context);
            } catch (Throwable $error) {
                // Transport errors can contain recipient data. Keep only identifiers.
                logger()->error('Booking email failed', $context + ['error' => $error::class]);
            }
        }, always: true);
    }
}
