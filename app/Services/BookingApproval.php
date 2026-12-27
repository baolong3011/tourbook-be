<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Tour;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BookingApproval
{
    // Stored in place of an admin id when the system acts by itself.
    public const SYSTEM = 0;

    // Lists pass $review from one query, so they do not look up transfers for every order.
    public static function actions(Booking $order, Tour $tour, ?bool $review = null): array
    {
        if (!in_array($order->status, ['pending', 'confirmed'], true)
            || $order->payment_status === 'refunded' || $order->holdDeadline()?->lte(now())) {
            return [];
        }
        $office = in_array($order->payment_method, [null, '', 'office'], true);
        if ($order->payment_method === 'sepay') {
            if ($review ?? Sepay::needsReview($order)) {
                return [];
            }
            if ($order->payment_status !== 'paid') {
                return [];
            }
        } elseif ($order->payment_method === 'vnpay') {
            if ($order->reviewAttempt || $order->latestAttempt?->active()) {
                return [];
            }
        } elseif (!$office) {
            return [];
        }

        $start = $order->departure_date;
        $canStart = $start && $start->gte(today()) && $tour->status === 'active';
        if ($order->payment_status !== 'paid') {
            $actions = [];
            if ($office && ($canStart || $order->status === 'confirmed') && $order->total_price > 0) {
                $actions[] = 'collect';
            }
            if ($order->status === 'pending') {
                $actions[] = 'reject';
            }
            return $actions;
        }
        if ($order->status === 'pending') {
            return $canStart ? ['confirm'] : [];
        }
        // VNPAY is a sandbox. Its orders are not on any passenger list, so there is no trip to complete.
        if ($order->payment_method === 'vnpay') {
            return [];
        }
        $end = $order->tripEnd();
        return $start && $end && $end->gte($start) && $end->lt(today()) && $tour->status !== 'cancelled'
            ? ['complete'] : [];
    }

    public static function hasHistory(): bool
    {
        // Existing development MySQL databases can stay unchanged.
        return !app()->environment('local') || Schema::hasTable('booking_admin_events');
    }

    public static function history(int $id)
    {
        return self::hasHistory()
            ? DB::table('booking_admin_events')->where('booking_id', $id)->orderByDesc('id')->get()
            : [];
    }

    public static function record(Booking $order, int $adminId, string $action, ?string $reason): void
    {
        $event = [
            'booking_id' => $order->id, 'admin_id' => $adminId, 'action' => $action,
            'from_status' => $order->getOriginal('status'), 'to_status' => $order->status,
            'from_payment' => $order->getOriginal('payment_status'), 'to_payment' => $order->payment_status,
            'order_total' => $order->total_price, 'reason' => $reason, 'created_at' => now(),
        ];
        if (self::hasHistory()) {
            DB::table('booking_admin_events')->insert($event);
        } else {
            unset($event['reason']);
            logger()->info('Local booking event', $event);
        }
    }
}
