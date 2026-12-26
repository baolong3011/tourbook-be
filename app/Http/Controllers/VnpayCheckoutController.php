<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Tour;
use App\Models\VnpayAttempt;
use App\Services\Vnpay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VnpayCheckoutController extends Controller
{
    public function retry(Request $request, int $id): JsonResponse
    {
        $owner = $request->user()->id;
        $order = Booking::byUser($owner)->where('payment_method', 'vnpay')->findOrFail($id);
        if (!Vnpay::checkoutEnabled()) {
            return response()->json(['success' => false, 'message' => 'Giao dịch thử nghiệm chỉ còn hỗ trợ tra cứu.'], 422);
        }
        return DB::transaction(function () use ($order, $request, $owner) {
            $tour = Tour::lockForUpdate()->findOrFail($order->tour_id);
            $booking = Booking::byUser($owner)->lockForUpdate()->findOrFail($order->id);
            if ($booking->status !== 'pending' || !in_array($booking->payment_status, ['pending', 'failed'], true)
                || !$booking->departure_date || $booking->departure_date->lt(today())
                || $booking->attempts()->where('state', 'review')->exists()) {
                return response()->json(['success' => false, 'message' => 'Đơn này không thể thanh toán lại.'], 409);
            }
            if (!$booking->latestAttempt?->active() &&
                $tour->remainingSlots($booking->departure_date->toDateString()) < $booking->participants) {
                return response()->json(['success' => false, 'message' => 'Ngày khởi hành đã hết chỗ.'], 409);
            }
            $attempt = Vnpay::start($booking, $request);
            return response()->json(['success' => true, 'data' => Vnpay::checkout($attempt)]);
        }, 3);
    }

    public function result(Request $request, string $reference): JsonResponse
    {
        // The return URL is untrusted. Only the verified IPN can change payment state.
        $attempt = VnpayAttempt::where('reference', $reference)
            ->whereHas('booking', fn ($q) => $q->byUser($request->user()->id))
            ->with('booking.tour:id,title')->firstOrFail();
        $booking = $attempt->booking;
        $review = $booking->reviewAttempt;
        return response()->json(['success' => true, 'data' => [
            'reference' => $attempt->reference,
            'vnpay_available' => Vnpay::checkoutEnabled(),
            'id' => $booking->id, 'booking_code' => $booking->booking_code, 'tour' => $booking->tour?->title,
            'total_price' => $booking->total_price, 'payment_reference' => $attempt->transaction_no,
            'status' => $booking->status, 'payment_status' => $booking->payment_status,
            'state' => $review ? 'review' : ($attempt->state === 'pending' && !$attempt->active() ? 'expired' : $attempt->state),
            'expires_at' => $attempt->expires_at->toIso8601String(),
        ]])->header('Cache-Control', 'private, no-store');
    }
}
