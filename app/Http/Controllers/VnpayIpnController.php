<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Tour;
use App\Models\VnpayAttempt;
use App\Services\Vnpay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class VnpayIpnController extends Controller
{
    private function reply(string $code, string $message): JsonResponse
    {
        return response()->json(['RspCode' => $code, 'Message' => $message])
            ->header('Cache-Control', 'no-store');
    }

    public function __invoke(Request $request): JsonResponse
    {
        // Read the original values, before PHP can collapse duplicate keys or trim spaces.
        $params = [];
        foreach (explode('&', (string) $request->server('QUERY_STRING')) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, null);
            $name = urldecode($name);
            if (!str_starts_with($name, 'vnp_')) {
                continue;
            }
            if ($value === null || isset($params[$name]) || !preg_match('/^vnp_[a-zA-Z0-9_]+$/D', $name)) {
                return $this->reply('97', 'Invalid signature');
            }
            $params[$name] = urldecode($value);
        }
        $signature = $params['vnp_SecureHash'] ?? '';
        if (!preg_match('/^[a-f0-9]{128}$/iD', $signature)) {
            return $this->reply('97', 'Invalid signature');
        }
        $secret = config('services.vnpay.hash_secret');
        $merchant = config('services.vnpay.tmn_code');
        if (!$secret || !$merchant) {
            return $this->reply('99', 'Merchant not configured');
        }
        unset($params['vnp_SecureHash'], $params['vnp_SecureHashType']);
        $expected = Vnpay::sign(Vnpay::query($params));
        if (!hash_equals($expected, strtolower($signature)) || ($params['vnp_TmnCode'] ?? '') !== $merchant) {
            return $this->reply('97', 'Invalid signature');
        }
        $ref = $params['vnp_TxnRef'] ?? '';
        $number = $params['vnp_TransactionNo'] ?? '';
        $response = $params['vnp_ResponseCode'] ?? '';
        $transaction = $params['vnp_TransactionStatus'] ?? '';
        if (!preg_match('/^TB[0-9]{8}[A-Z0-9]{4}(?:R[A-Z0-9]{10})?$/D', $ref) || !preg_match('/^[0-9]{1,20}$/D', $number)
            || !preg_match('/^[0-9]{2}$/D', $response) || !preg_match('/^[0-9]{2}$/D', $transaction)
            || ($params['vnp_CurrCode'] ?? 'VND') !== 'VND') {
            return $this->reply('99', 'Invalid data');
        }

        try {
            $order = VnpayAttempt::where('reference', $ref)->first()?->booking;
            if (!$order) {
                return $this->reply('01', 'Order not found');
            }
            return DB::transaction(function () use ($order, $params, $ref, $number, $response, $transaction) {
                $tour = Tour::lockForUpdate()->find($order->tour_id);
                $booking = Booking::where('payment_method', 'vnpay')->lockForUpdate()->find($order->id);
                $attempt = $booking?->attempts()->where('reference', $ref)->lockForUpdate()->first();
                if (!$booking || !$attempt) {
                    return $this->reply('01', 'Order not found');
                }
                $amount = Vnpay::amount($booking);
                if ($amount < 1 || $attempt->amount !== $amount || ($params['vnp_Amount'] ?? '') !== (string) $amount) {
                    return $this->reply('04', 'Invalid amount');
                }
                $paid = $response === '00' && $transaction === '00';
                if ($paid && (int) $number === 0) {
                    return $this->reply('99', 'Invalid transaction');
                }
                if (!in_array($attempt->state, ['pending', 'expired'], true)) {
                    return $this->reply('02', 'Order already processed');
                }
                $attempt->response_code = $response;
                $attempt->transaction_status = $transaction;
                $attempt->transaction_no = (int) $number > 0 ? $number : null;
                $current = $booking->latestAttempt->is($attempt);
                $payable = $booking->payment_status === 'pending'
                    && in_array($booking->status, ['pending', 'confirmed'], true);
                // A delayed notification must not consume seats that have been sold again.
                $capacity = !$paid || $attempt->active() || ($tour && $booking->departure_date
                    && $booking->departure_date->gte(today())
                    && $tour->remainingSlots($booking->departure_date->toDateString()) >= $booking->participants);
                if (!$current || !$payable || !$capacity) {
                    $attempt->state = $paid ? 'review' : 'expired';
                    $attempt->saveOrFail();
                    if ($paid) {
                        logger()->warning('VNPAY payment requires reconciliation', ['reference' => $ref]);
                    }
                    return $this->reply('99', 'Order not payable');
                }
                $attempt->state = $paid ? 'paid' : ($response === '24' ? 'cancelled' : ($response === '11' ? 'expired' : 'failed'));
                $attempt->saveOrFail();
                $booking->payment_status = $paid ? 'paid' : 'failed';
                $booking->payment_reference = $attempt->transaction_no;
                $booking->saveOrFail();
                if ($paid) {
                    $id = $booking->id;
                    DB::afterCommit(fn () => app()->terminating(fn () => $this->sendReceipt($id)));
                }
                return $this->reply('00', 'Confirm Success');
            }, 3);
        } catch (Throwable $error) {
            report($error);
            return $this->reply('99', 'Processing error');
        }
    }

    private function sendReceipt(int $id): void
    {
        try {
            $booking = Booking::with('customers', 'user', 'tour')->findOrFail($id);
            $email = $booking->customers->first()?->email ?? $booking->user?->email;
            if ($email && $booking->payment_status === 'paid') {
                Mail::send('emails.vnpay-receipt', compact('booking'), fn ($mail) => $mail->to($email)
                    ->subject('[Sandbox] Xác nhận thanh toán VNPAY - '.$booking->booking_code));
            }
        } catch (Throwable $error) {
            report($error);
        }
    }
}
