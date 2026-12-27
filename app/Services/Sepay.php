<?php

namespace App\Services;

use App\Mail\BookingNoticeMail;
use App\Mail\SepayReceiptMail;
use App\Models\Booking;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

use function Illuminate\Support\defer;

final class Sepay
{
    // The bank's clock may differ from ours, and some banks round the time to the minute.
    private const CLOCK_MARGIN_MINUTES = 5;

    public static function configured(): bool
    {
        return config('services.sepay.enabled') === true && extension_loaded('gd') && self::webhookConfigured();
    }

    public static function allowed(User $user): bool
    {
        return $user->is_admin || config('services.sepay.customers_enabled') === true;
    }

    // Keep callbacks available for existing payments while checkout is closed.
    public static function webhookConfigured(): bool
    {
        $secret = config('services.sepay.webhook_secret');

        return (config('services.sepay.enabled') === true || config('services.sepay.webhook_only') === true)
            && is_string($secret) && trim($secret) !== ''
            && VietQr::validAccount(config('services.sepay.account_number'))
            && Schema::hasTable('sepay_transfers');
    }

    public static function authentic(Request $request): bool
    {
        $time = (string) $request->header('X-SePay-Timestamp');
        if (!preg_match('/^\d{10}$/D', $time) || abs(now()->timestamp - (int) $time) > 300) {
            return false;
        }

        $signature = hash_hmac('sha256', $time.'.'.$request->getContent(), config('services.sepay.webhook_secret'));

        return hash_equals('sha256='.$signature, (string) $request->header('X-SePay-Signature'));
    }

    public static function checkout(Booking $booking): array
    {
        return [
            'provider' => 'sepay',
            'reference' => $booking->booking_code,
            'amount_vnd' => (int) $booking->total_price,
            'expires_at' => $booking->sepayDeadline()->toIso8601String(),
        ];
    }

    // Both booking lists already load tours. Resolve discrepancies in one query per page.
    public static function attachStates(Collection $bookings): void
    {
        $orders = $bookings->where('payment_method', 'sepay');
        if ($orders->isEmpty()) {
            return;
        }
        $review = self::reviewIds($orders);
        foreach ($orders as $order) {
            $order->setAttribute('sepay_state', self::state($order, $review->has($order->id)));
        }
    }

    public static function state(Booking $booking, ?bool $review = null): string
    {
        return match (true) {
            $review ?? self::needsReview($booking) => 'review',
            $booking->payment_status === 'paid' => 'paid',
            $booking->status === 'cancelled' => 'cancelled',
            !$booking->sepayDeadline()->isFuture() => 'expired',
            $booking->status !== 'pending' || $booking->payment_status !== 'pending'
                || !$booking->departure_date?->gte(today()) || $booking->tour?->status !== 'active' => 'unavailable',
            default => 'pending',
        };
    }

    // Only called at reservation time or after rechecking the order on an authenticated request.
    public static function qrCheckout(Booking $booking): array
    {
        $details = self::checkout($booking);
        if ($booking->payment_method !== 'sepay' || $booking->total_price !== $details['amount_vnd'].'.00') {
            throw new \InvalidArgumentException('Invalid SePay booking.');
        }

        return $details + [
            'bank' => 'MBBank',
            'qr_data_uri' => VietQr::pngDataUri(
                config('services.sepay.account_number'), $details['amount_vnd'], $details['reference']
            ),
        ];
    }

    // Only keep incoming transfers for known SePay orders. Never persist private account history.
    public static function receive(array $event): void
    {
        $code = strtoupper($event['code'] ?? '');
        if ($event['transferType'] !== 'in'
            || !in_array(strtoupper($event['gateway']), ['MB', 'MBBANK'], true)
            || $event['accountNumber'] !== config('services.sepay.account_number')
            || !preg_match('/^TB[0-9]{8}[A-Z0-9]{4}$/D', $code)) {
            return;
        }

        $order = Booking::where('payment_method', 'sepay')->where('booking_code', $code)->first();
        if (!$order) {
            return;
        }

        DB::transaction(function () use ($order, $event) {
            // Lock in the same order as checkout and VNPAY to serialize changes to available seats.
            $tour = Tour::lockForUpdate()->find($order->tour_id);
            $booking = Booking::where('payment_method', 'sepay')->lockForUpdate()->findOrFail($order->id);
            if (DB::table('sepay_transfers')->where('sepay_id', $event['id'])->exists()) {
                return;
            }

            $outcome = self::classify($booking, $tour, $event);
            DB::table('sepay_transfers')->insert([
                'sepay_id' => $event['id'],
                'booking_id' => $booking->id,
                'amount_vnd' => $event['transferAmount'],
                'bank_reference' => $event['referenceCode'] ?? null,
                'transferred_at' => $event['transactionDate'],
                'outcome' => $outcome,
                'created_at' => now(),
            ]);

            if ($outcome === 'paid') {
                self::settle($booking, $event, BookingApproval::SYSTEM, 'Tự xác nhận khi SePay báo nhận đủ tiền.');
            } else {
                logger()->warning('SePay transfer requires review', [
                    'booking_id' => $booking->id, 'sepay_id' => $event['id'], 'reason' => $outcome,
                ]);
                DB::afterCommit(static function () use ($booking, $event, $outcome) {
                    BookingMailer::toCustomer($booking, 'sepay_review', BookingNoticeMail::paymentReview($booking, $event));
                    BookingMailer::toAdmin($booking, 'sepay_review_admin',
                        BookingNoticeMail::paymentReviewForAdmin($booking, $event, $outcome));
                });
            }
        }, 3);
    }

    // SePay does not send a delivered callback again, so staff judge the saved transfer by the current rules.
    // Only a single transfer refused for its time qualifies. Staff cannot override the rules here.
    public static function recheck(int $bookingId, int $adminId): bool
    {
        $order = Booking::where('payment_method', 'sepay')->findOrFail($bookingId);

        return DB::transaction(function () use ($order, $adminId) {
            $tour = Tour::lockForUpdate()->find($order->tour_id);
            $booking = Booking::where('payment_method', 'sepay')->lockForUpdate()->findOrFail($order->id);
            $transfers = DB::table('sepay_transfers')->where('booking_id', $booking->id)->get();
            if ($transfers->count() !== 1 || $transfers[0]->outcome !== 'outside_window') {
                return false;
            }
            $event = [
                'id' => (int) $transfers[0]->sepay_id,
                'transferAmount' => (int) $transfers[0]->amount_vnd,
                'transactionDate' => (string) $transfers[0]->transferred_at,
            ];
            if (self::classify($booking, $tour, $event) !== 'paid') {
                return false;
            }
            DB::table('sepay_transfers')->where('sepay_id', $event['id'])->update(['outcome' => 'paid']);
            self::settle($booking, $event, $adminId, 'Xét lại giao dịch SePay #'.$event['id'].': đủ tiền, đúng hạn.');

            return true;
        }, 3);
    }

    // The exact amount arrived for an open order, so there is nothing left for staff to decide.
    private static function settle(Booking $booking, array $event, int $actor, string $reason): void
    {
        $booking->payment_status = 'paid';
        $booking->status = 'confirmed';
        $booking->payment_reference = (string) $event['id'];
        BookingApproval::record($booking, $actor, 'confirm', $reason);
        $booking->saveOrFail();

        // Only the first successful transition schedules a receipt. Never hold locks for SMTP.
        $bookingId = $booking->id;
        $transferId = $event['id'];
        DB::afterCommit(static fn () => defer(
            static fn () => self::sendReceipt($bookingId, $transferId),
            always: true,
        ));
        $amount = $event['transferAmount'];
        DB::afterCommit(static fn () => BookingMailer::toAdmin($booking, 'sepay_paid_admin',
            BookingNoticeMail::paidAndConfirmed($booking, $amount)));
    }

    private static function sendReceipt(int $bookingId, int $transferId): void
    {
        try {
            $booking = Booking::with('tour')->where('payment_method', 'sepay')
                ->where('payment_status', 'paid')->where('payment_reference', (string) $transferId)
                ->findOrFail($bookingId);
            $transfer = DB::table('sepay_transfers')->where('booking_id', $bookingId)
                ->where('sepay_id', $transferId)->where('outcome', 'paid')->firstOrFail();

            $customer = $booking->customers()->orderBy('id')->first();
            $email = trim((string) $customer?->email) ?: $booking->user?->email;
            if (!$email) {
                throw new \UnexpectedValueException('Missing booking email');
            }

            Mail::to($email)->send(new SepayReceiptMail(
                $booking, $customer?->full_name, $transfer->amount_vnd, $transfer->transferred_at,
            ));
        } catch (Throwable $error) {
            // SMTP errors can contain recipient data. Keep only identifiers for reconciliation.
            logger()->error('SePay receipt failed', [
                'booking_id' => $bookingId, 'sepay_id' => $transferId, 'error' => $error::class,
            ]);
        }
    }

    private static function classify(Booking $booking, ?Tour $tour, array $event): string
    {
        if ($booking->payment_status === 'paid') {
            return 'additional_payment';
        }
        if ($booking->status !== 'pending' || $booking->payment_status !== 'pending'
            || $tour?->status !== 'active' || !$booking->departure_date?->gte(today())) {
            return 'not_payable';
        }
        $sent = Carbon::parse($event['transactionDate']);
        if ($sent->lt($booking->created_at->copy()->subMinutes(self::CLOCK_MARGIN_MINUTES))
            || $sent->gt(now()->addMinutes(self::CLOCK_MARGIN_MINUTES))) {
            return 'outside_window';
        }
        // The callback can be late, for example while the server was asleep. Money sent in time still
        // counts when nobody else took the released seats.
        if (!$booking->sepayDeadline()->isFuture() && ($sent->gte($booking->sepayDeadline())
            || $tour->remainingSlots($booking->departure_date->toDateString()) < $booking->participants)) {
            return 'outside_window';
        }
        if ($booking->total_price !== $event['transferAmount'].'.00') {
            return 'amount_mismatch';
        }
        if (DB::table('sepay_transfers')->where('booking_id', $booking->id)
            ->where('sepay_id', '!=', $event['id'])->where('outcome', '!=', 'paid')->exists()) {
            return 'prior_discrepancy';
        }

        return 'paid';
    }

    // Ids of orders with an unresolved transfer, as keys.
    public static function reviewIds(Collection $orders): \Illuminate\Support\Collection
    {
        return DB::table('sepay_transfers')->whereIn('booking_id', $orders->modelKeys())
            ->where('outcome', '!=', 'paid')->pluck('booking_id')->flip();
    }

    public static function needsReview(Booking $booking): bool
    {
        return DB::table('sepay_transfers')->where('booking_id', $booking->id)
            ->where('outcome', '!=', 'paid')->exists();
    }
}
