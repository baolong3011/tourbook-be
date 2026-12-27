<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\Sepay;
use App\Services\Vnpay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SepayController extends Controller
{
    public function webhook(Request $request): JsonResponse
    {
        if (!Sepay::webhookConfigured()) {
            return response()->json(['success' => false], 503);
        }
        if (!Sepay::authentic($request)) {
            return response()->json(['success' => false], 401);
        }

        // Read only the signed JSON body. Query parameters must never supply payment data.
        $event = json_decode($request->getContent(), true);
        // SePay's signed dashboard probe has no real transaction ID or recipient.
        $probe = is_array($event) && ($event['id'] ?? null) === 0
            && is_string($event['accountNumber'] ?? null)
            && $event['accountNumber'] !== config('services.sepay.account_number');
        if (!is_array($event) || !is_int($event['id'] ?? null) || !is_int($event['transferAmount'] ?? null)
            || Validator::make($event, [
                'id' => $probe ? 'integer|in:0' : 'required|integer|min:1',
                'gateway' => 'required|string|max:64',
                'accountNumber' => $probe ? 'present|string|max:64' : 'required|string|max:64',
                'transferType' => 'required|in:in,out',
                'transferAmount' => 'required|integer|min:1',
                'transactionDate' => 'required|date_format:Y-m-d H:i:s',
                'code' => 'nullable|string|max:64',
                'referenceCode' => 'nullable|string|max:128',
            ])->fails()) {
            return response()->json(['success' => false], 422);
        }

        if (!$probe) {
            Sepay::receive($event);
        }

        return response()->json(['success' => true]);
    }

    public function recheck(Request $request, int $id): JsonResponse
    {
        if (!Sepay::recheck($id, $request->user()->id)) {
            $booking = Booking::findOrFail($id);
            if (Sepay::state($booking) === 'paid') {
                return response()->json(['success' => true, 'message' => 'Đơn này đã được ghi nhận thanh toán trước đó.']);
            }
            return response()->json(['success' => false, 'message' => 'Chưa thể xác nhận: tiền phải đủ, chuyển trong thời gian giữ chỗ và tour còn chỗ. Hãy đối chiếu sao kê và liên hệ khách.'], 409);
        }

        return response()->json(['success' => true, 'message' => 'Đã ghi nhận thanh toán và xác nhận đơn.']);
    }

    public function options(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => [
            'available' => Sepay::allowed($request->user()) && Sepay::configured(),
            'vnpay_available' => Vnpay::checkoutEnabled(),
            'hold_minutes' => Booking::SEPAY_HOLD_MINUTES,
        ]])->header('Cache-Control', 'private, no-store');
    }

    // Refresh only visible SePay payments, without resending customers, images or QR codes.
    public function updates(Request $request): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer', 'min:1']]);
        $orders = Booking::where('payment_method', 'sepay')
            ->when(!$request->user()->is_admin, fn ($q) => $q->byUser($request->user()->id))
            ->whereIn('id', $request->input('ids'))->with('tour:id,status')
            ->get(['id', 'tour_id', 'status', 'created_at', 'departure_date', 'payment_method', 'payment_status', 'payment_reference']);
        Sepay::attachStates($orders);

        return response()->json(['success' => true, 'data' => $orders->map(fn ($order) =>
            $order->only(['id', 'status', 'payment_status', 'payment_reference', 'sepay_state'])
        )])->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $request, int $id): JsonResponse
    {
        $booking = Booking::byUser($request->user()->id)->where('payment_method', 'sepay')->with('tour:id,title,status')->findOrFail($id);
        $state = Sepay::state($booking);
        return response()->json(['success' => true, 'data' => Sepay::checkout($booking) + [
            'state' => $state,
            'booking_status' => $booking->status,
            'can_pay' => $state === 'pending' && Sepay::allowed($request->user()) && Sepay::configured(),
            'server_time' => now()->toIso8601String(),
            'tour_title' => $booking->tour?->title,
            'payment_status' => $booking->payment_status,
            'payment_reference' => $booking->payment_reference,
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function qr(Request $request, int $id): JsonResponse
    {
        $booking = Booking::byUser($request->user()->id)->where('payment_method', 'sepay')->findOrFail($id);
        if (!Sepay::allowed($request->user())) {
            return response()->json(['success' => false, 'message' => 'Bạn không có quyền mở mã thanh toán.'], 403);
        }
        if (!Sepay::configured()) {
            return response()->json(['success' => false, 'message' => 'SePay chưa được kích hoạt.'], 503);
        }
        $state = Sepay::state($booking);
        if ($state !== 'pending') {
            return response()->json(['success' => false, 'state' => $state,
                'message' => 'Đơn này không còn nhận thanh toán. Vui lòng kiểm tra trạng thái đơn.'], 409)
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->json(['success' => true, 'data' => Sepay::qrCheckout($booking)])
            ->header('Cache-Control', 'private, no-store');
    }
}
