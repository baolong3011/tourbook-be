<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Tour;
use App\Services\Vnpay;
use App\Services\Sepay;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use App\Mail\BookingConfirmationMail;
use App\Mail\BookingStatusUpdateMail;
use App\Mail\NewBookingAdminMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $query = Booking::with(['user', 'tour', 'selectedHotel', 'customers', 'latestAttempt', 'reviewAttempt']);

        // Filter by user (for user's own bookings)
        if ($request->has('user_id')) {
            $query->byUser($request->user_id);
        }

        // Filter by status
        if ($request->has('status')) {
            $query->byStatus($request->status);
        }

        // Filter by payment status
        if ($request->has('payment_status')) {
            $query->byPaymentStatus($request->payment_status);
        }

        // Filter by date range
        if ($request->has('date_from')) {
            $query->where('booking_date', '>=', $request->date_from);
        }
        if ($request->has('date_to')) {
            $end = $request->date_to;
            if (is_string($end) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
                $end .= ' 23:59:59';
            }
            $query->where('booking_date', '<=', $end);
        }

        $bookings = $query->orderBy('booking_date', 'desc')
                         ->orderByDesc('created_at')
                         ->orderByDesc('id')
                         ->paginate($request->get('per_page', 15));
        Sepay::attachStates($bookings->getCollection());

        return response()->json([
            'success' => true,
            'data' => $bookings
        ]);
    }

    public function show(Request $request, $id)
    {
        $booking = Booking::with(['user', 'tour.vehicle', 'tour.category', 'selectedHotel', 'customers', 'latestAttempt', 'reviewAttempt'])
                         ->when(!$request->is('api/v1/admin/*'), fn ($q) => $q->byUser($request->user()->id))
                         ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $booking
        ]);
    }

    public function store(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'tour_id' => 'required|exists:tours,id',
                'selected_hotel_id' => 'nullable|exists:hotels,id',
                'participants' => 'required|integer|min:1|max:10',
                'total_price' => 'nullable|numeric|min:0',
                'payment_method' => 'nullable|in:office,vnpay,sepay',
                'departure_date' => 'nullable|date_format:Y-m-d',
                'special_requests' => 'nullable|string',
                'notes' => 'nullable|string',
                'customers' => 'required|array|min:1',
                'customers.*.full_name' => 'required|string|max:255',
                'customers.*.email' => 'required|email|max:191',
                'customers.*.phone' => 'required|string|max:20',
                'customers.*.date_of_birth' => 'nullable|date',
                'customers.*.gender' => 'nullable|in:male,female,other',
                'customers.*.nationality' => 'nullable|string|max:100',
                'customers.*.passport_number' => 'nullable|string|max:50',
                'customers.*.passport_expiry' => 'nullable|date',
                'customers.*.emergency_contact_name' => 'nullable|string|max:255',
                'customers.*.emergency_contact_phone' => 'nullable|string|max:20',
                'customers.*.dietary_requirements' => 'nullable|string',
                'customers.*.medical_conditions' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                \Log::error('Booking validation failed:', $validator->errors()->toArray());
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->has('departure_date')
                        ? 'Ngày khởi hành không hợp lệ.'
                        : 'Dữ liệu không hợp lệ',
                    'errors' => $validator->errors()
                ], 422);
            }

            if ($request->payment_method === 'vnpay' && !Vnpay::checkoutEnabled()) {
                return response()->json(['success' => false, 'message' => 'Phương thức thanh toán này đã tắt. Vui lòng tải lại trang và chọn phương thức khác.'], 422);
            }
            if ($request->payment_method === 'sepay') {
                if (!Sepay::allowed($request->user())) {
                    return response()->json(['success' => false, 'message' => 'SePay chỉ dành cho quản trị viên thử nghiệm.'], 403);
                }
                if (!Sepay::configured()) {
                    return response()->json(['success' => false, 'message' => 'SePay chưa được kích hoạt.'], 503);
                }
            }
            $booking = DB::transaction(fn () => $this->reserve($request), 3);
            if ($booking instanceof JsonResponse) {
                return $booking;
            }

            $booking->load(['user', 'tour', 'selectedHotel', 'customers']);

            // Track 'booking' interaction (cho Recommendation System) — silent fail
            if ($booking->user_id) {
                try {
                    \App\Models\Interaction::track(
                        (int) $booking->user_id,
                        (int) $booking->tour_id,
                        'booking',
                        ['booking_code' => $booking->booking_code, 'participants' => $booking->participants]
                    );
                } catch (\Throwable $e) {
                    \Log::warning('Track booking interaction failed: ' . $e->getMessage());
                }
            }

            \Log::info('Booking created successfully:', ['booking_id' => $booking->id]);

            // Send confirmation email AFTER response is returned to client
            // (avoid blocking the booking response on slow SMTP)
            $customerEmail = $request->customers[0]['email'] ?? null;
            $bookingId = $booking->id;
            // Admin email — đổi ở config('app.admin_email') hoặc giữ default
            $adminEmail = config('app.admin_email', 'admin@tourbook.com');

            app()->terminating(function () use ($customerEmail, $adminEmail, $bookingId) {
                try {
                    $b = Booking::with(['user', 'tour', 'selectedHotel', 'customers'])->find($bookingId);
                    if (!$b) return;

                    // 1) Send confirmation to customer
                    if ($customerEmail) {
                        try {
                            Mail::to($customerEmail)->send(new BookingConfirmationMail($b));
                            \Log::info('Confirmation email sent to:', ['email' => $customerEmail]);
                        } catch (\Throwable $e) {
                            \Log::error('Failed to send confirmation email:', ['error' => $e->getMessage()]);
                        }
                    }

                    // 2) Send notification to admin
                    if ($adminEmail) {
                        try {
                            Mail::to($adminEmail)->send(new NewBookingAdminMail($b));
                            \Log::info('Admin notification sent to:', ['email' => $adminEmail]);
                        } catch (\Throwable $e) {
                            \Log::error('Failed to send admin notification:', ['error' => $e->getMessage()]);
                        }
                    }
                } catch (\Throwable $e) {
                    \Log::error('Email pipeline error:', ['error' => $e->getMessage()]);
                }
            });

            return response()->json([
                'success' => true,
                'message' => match ($booking->payment_method) {
                    'vnpay' => 'Đã giữ chỗ. Vui lòng thanh toán qua VNPAY.',
                    'sepay' => 'Đã giữ chỗ. Đang chờ xác nhận chuyển khoản qua SePay.',
                    default => 'Đặt tour thành công. Email xác nhận sẽ được gửi trong giây lát!',
                },
                'data' => $booking
            ], 201)->header('Cache-Control', 'private, no-store');
        } catch (\Exception $e) {
            \Log::error('Booking creation failed:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Không thể tạo đơn đặt tour. Vui lòng thử lại.'
            ], 500);
        }
    }

    private function reserve(Request $request): Booking|JsonResponse
    {
        // Every writer locks the same tour before reading the date-specific inventory.
        $tour = Tour::lockForUpdate()->findOrFail($request->tour_id);
        $bookedAt = now();
        $departure = $request->date('departure_date', '!Y-m-d') ?? $tour->departure_date;
        if (!$departure || $departure->lt($bookedAt->copy()->startOfDay())) {
            $message = 'Vui lòng chọn ngày khởi hành từ hôm nay trở đi.';
            return response()->json(['success' => false, 'message' => $message,
                'errors' => ['departure_date' => [$message]]], 422);
        }

        $nights = max(0, $tour->duration - 1);
        $end = $departure->copy()->addDays($nights);
        if ($end->year > 9999) {
            return response()->json(['success' => false, 'message' => 'Ngày kết thúc vượt giới hạn cho phép.'], 422);
        }

        $count = (int) $request->participants;
        if ($tour->remainingSlots($departure->toDateString()) < $count) {
            return $this->insufficientSlots();
        }

        $total = $tour->base_price * $count;
        if ($request->filled('selected_hotel_id')) {
            $hotel = $tour->hotels()->whereKey($request->selected_hotel_id)->where('hotels.status', 'active')->first();
            if (!$hotel) {
                return response()->json(['success' => false, 'message' => 'Khách sạn không có trong tour này.'], 422);
            }
            $total += $hotel->price_per_night * $nights;
        }
        $total = round($total, 2);
        if ($request->filled('total_price') && round((float) $request->total_price, 2) !== $total) {
            return response()->json(['success' => false,
                'message' => 'Giá tour đã thay đổi. Vui lòng tải lại và kiểm tra tổng tiền.'], 409);
        }

        if ($request->payment_method === 'sepay' && ($total < 1 || floor($total) !== $total)) {
            return response()->json(['success' => false, 'message' => 'SePay cần số tiền nguyên dương theo VND.'], 422);
        }
        if ($request->payment_method === 'vnpay' && $total < 1) {
            return response()->json(['success' => false, 'message' => 'Số tiền không hợp lệ.'], 422);
        }
        $booking = Booking::create([
            'booking_code' => 'TB' . $bookedAt->format('Ymd') . strtoupper(Str::random(4)),
            'user_id' => $request->user()->id,
            'tour_id' => $tour->id,
            'selected_hotel_id' => $request->selected_hotel_id,
            'participants' => $count,
            'total_price' => $total,
            'status' => 'pending',
            'payment_status' => 'pending',
            'payment_method' => $request->payment_method,
            'booking_date' => $bookedAt,
            'departure_date' => $departure,
            'return_date' => $end,
            'special_requests' => $request->special_requests,
            'notes' => $request->notes,
        ]);

        $booking->customers()->createMany($request->customers);
        if ($booking->payment_method === 'vnpay') {
            $attempt = Vnpay::start($booking, $request);
            $booking->setAttribute('checkout', Vnpay::checkout($attempt));
        } elseif ($booking->payment_method === 'sepay') {
            $booking->setAttribute('checkout', Sepay::qrCheckout($booking));
        }
        return $booking;
    }

    private function insufficientSlots(): JsonResponse
    {
        return response()->json(['success' => false,
            'message' => 'Không đủ chỗ cho ngày khởi hành này. Vui lòng chọn ngày khác hoặc giảm số khách.'], 400);
    }

    public function update(Request $request, $id)
    {

        $validator = Validator::make($request->all(), [
            'status' => 'in:pending,confirmed,cancelled,completed,refunded',
            'payment_status' => 'in:pending,paid,failed,refunded',
            'payment_method' => 'nullable|string|max:50',
            'payment_reference' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ',
                'errors' => $validator->errors()
            ], 422);
        }

        $tourId = Booking::findOrFail($id)->tour_id;
        $change = DB::transaction(function () use ($id, $request, $tourId) {
            $tour = Tour::lockForUpdate()->findOrFail($tourId);
            $booking = Booking::lockForUpdate()->findOrFail($id);
            $old = $booking->status;
            $new = $request->status ?? $old;
            if ($booking->payment_method === 'vnpay') {
                foreach (['payment_status', 'payment_method', 'payment_reference'] as $field) {
                    if ($request->has($field) && $request->input($field) !== $booking->$field) {
                        return response()->json(['success' => false, 'message' => 'Giao dịch thử nghiệm được cập nhật tự động. Vui lòng tải lại đơn.'], 409);
                    }
                }
                if (in_array($new, ['confirmed', 'completed'], true) && $booking->payment_status !== 'paid') {
                    return response()->json(['success' => false, 'message' => 'Giao dịch thử nghiệm chưa được xác nhận.'], 409);
                }
                if ($new !== $old && ($new === 'refunded' || ($new === 'cancelled' &&
                    ($booking->payment_status === 'paid' || $booking->latestAttempt?->active())))) {
                    return response()->json(['success' => false, 'message' => 'Không thể hủy hoặc hoàn tiền khi giao dịch đang mở hoặc đã thanh toán.'], 409);
                }
            } elseif ($booking->payment_method === 'sepay') {
                foreach (['payment_status', 'payment_method', 'payment_reference'] as $field) {
                    if ($request->has($field) && $request->input($field) !== $booking->$field) {
                        return response()->json(['success' => false, 'message' => 'SePay tự cập nhật thanh toán.'], 409);
                    }
                }
                if ($old !== $new) {
                    $paid = $booking->payment_status === 'paid';
                    $canCancel = !$paid && !$booking->sepayDeadline()->isFuture() && $new === 'cancelled';
                    if (Sepay::needsReview($booking) || (!$canCancel && !($paid && in_array($new, ['confirmed', 'completed'], true)))) {
                        return response()->json(['success' => false, 'message' => 'Cần kiểm tra giao dịch SePay trước khi đổi trạng thái.'], 409);
                    }
                }
            } elseif (strtolower(trim((string) $request->payment_method)) === 'sepay') {
                return response()->json(['success' => false, 'message' => 'Chỉ chọn SePay khi tạo đơn.'], 422);
            } elseif (strtolower(trim((string) $request->payment_method)) === 'vnpay') {
                return response()->json(['success' => false, 'message' => 'Không thể đổi đơn sang thanh toán thử nghiệm.'], 422);
            }
            $released = ['cancelled', 'refunded'];
            if (in_array($old, $released, true) && !in_array($new, $released, true)) {
                $date = $booking->departure_date ?? $tour->departure_date;
                if (!$date || $tour->remainingSlots($date->toDateString()) < $booking->participants) {
                    return $this->insufficientSlots();
                }
            }
            $booking->update($request->only([
                'status', 'payment_status', 'payment_method', 'payment_reference', 'notes',
            ]));
            return [$booking, $old, $new];
        }, 3);
        if ($change instanceof JsonResponse) {
            return $change;
        }
        [$booking, $oldStatus, $newStatus] = $change;

        $booking->load(['user', 'tour', 'selectedHotel', 'customers']);

        // Gửi email thông báo cho khách KHI status đổi sang confirmed/cancelled/completed/refunded
        $shouldNotify = ['confirmed', 'cancelled', 'completed', 'refunded'];
        if ($oldStatus !== $newStatus && in_array($newStatus, $shouldNotify, true)) {
            // Ưu tiên customer email, fallback user email
            $recipientEmail = $booking->customers->first()->email ?? ($booking->user->email ?? null);
            if ($recipientEmail) {
                try {
                    Mail::to($recipientEmail)->send(new BookingStatusUpdateMail($booking));
                    \Log::info('Status update email sent:', ['email' => $recipientEmail, 'status' => $newStatus]);
                } catch (\Throwable $e) {
                    \Log::warning('Status update email failed:', ['error' => $e->getMessage()]);
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Cập nhật đặt tour thành công',
            'data' => $booking
        ]);
    }

    public function destroy($id)
    {
        $order = Booking::findOrFail($id);
        if ($order->payment_method === 'sepay') {
            return response()->json(['success' => false, 'message' => 'Cần giữ đơn SePay để đối soát giao dịch.'], 409);
        }
        if ($order->payment_method === 'vnpay') {
            return response()->json(['success' => false, 'message' => 'Cần giữ đơn thử nghiệm để đối soát giao dịch.'], 409);
        }
        $tourId = $order->tour_id;
        DB::transaction(function () use ($id, $tourId) {
            Tour::lockForUpdate()->findOrFail($tourId);
            Booking::lockForUpdate()->findOrFail($id)->delete();
        }, 3);

        return response()->json([
            'success' => true,
            'message' => 'Xóa đặt tour thành công'
        ]);
    }

    public function myBookings(Request $request)
    {
        $userId = $request->user()->id;

        $bookings = Booking::with(['tour', 'selectedHotel', 'customers', 'latestAttempt', 'reviewAttempt'])
                          ->byUser($userId)
                          ->orderBy('created_at', 'desc')
                          ->paginate($request->get('per_page', 10));
        Sepay::attachStates($bookings->getCollection());
        foreach ($bookings->getCollection()->where('payment_method', 'vnpay') as $booking) {
            $booking->setAttribute('vnpay_available', Vnpay::checkoutEnabled());
        }

        return response()->json([
            'success' => true,
            'data' => $bookings
        ]);
    }

    public function statistics()
    {
        $stats = [
            'total_bookings' => Booking::count(),
            'pending_bookings' => Booking::byStatus('pending')->count(),
            'confirmed_bookings' => Booking::byStatus('confirmed')->count(),
            'cancelled_bookings' => Booking::byStatus('cancelled')->count(),
            'completed_bookings' => Booking::byStatus('completed')->count(),
            'total_revenue' => Booking::byPaymentStatus('paid')->sum('total_price'),
            'recent_bookings' => Booking::recent(7)->count(),
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }
}

