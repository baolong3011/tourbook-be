<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Tour;
use App\Services\BookingApproval;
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

        if ($request->is('api/v1/admin/*')) {
            if ($booking->payment_method === 'sepay') {
                $booking->setAttribute('sepay_state', Sepay::state($booking));
            }
            $booking->setAttribute('admin_actions', $booking->tour ? BookingApproval::actions($booking, $booking->tour) : []);
            $booking->setAttribute('admin_history', BookingApproval::history($booking->id));
        }

        return response()->json([
            'success' => true,
            'data' => $booking
        ]);
    }

    // Read-only. Include successful transfers in totals for orders with extra payments.
    public function reconciliation(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'code' => 'nullable|string|max:50',
            'page' => 'sometimes|integer|min:1|max:1000000',
        ]);
        $orders = DB::table('sepay_transfers as t')
            ->join('bookings as b', 'b.id', '=', 't.booking_id')
            ->where('b.payment_method', 'sepay')
            ->when(isset($filters['code']), fn ($q) => $q->where('b.booking_code', strtoupper(trim($filters['code']))))
            ->where('t.outcome', '!=', 'paid')
            ->groupBy('b.id', 'b.booking_code', 'b.total_price')
            ->select('b.id', 'b.booking_code', 'b.total_price')
            ->orderByRaw('MAX(t.created_at) DESC')->orderByDesc('b.id')
            ->simplePaginate(10);

        $transfers = DB::table('sepay_transfers')
            ->whereIn('booking_id', $orders->getCollection()->pluck('id'))
            ->orderByDesc('transferred_at')->orderByDesc('sepay_id')
            ->get(['booking_id', 'sepay_id', 'amount_vnd', 'outcome', 'bank_reference', 'transferred_at'])
            ->groupBy('booking_id');
        foreach ($orders as $order) {
            $order->transfers = $transfers->get($order->id, collect());
            $order->received = $order->transfers->sum('amount_vnd');
            foreach ($order->transfers as $transfer) {
                $transfer->sepay_id = (string) $transfer->sepay_id;
            }
        }
        return response()->json(['success' => true, 'data' => $orders->items(), 'has_more' => $orders->hasMorePages()])
            ->header('Cache-Control', 'private, no-store');
    }

    // Admin-only departure list, independent of the bookings page size.
    public function passengers(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'departure_date' => 'required|date_format:Y-m-d',
            'tour_id' => 'sometimes|integer|min:1',
        ]);
        $orders = Booking::query()
            ->whereDate('departure_date', $filters['departure_date'])
            ->when(isset($filters['tour_id']), fn ($q) => $q->where('tour_id', $filters['tour_id']))
            ->whereIn('status', ['confirmed', 'completed'])->where('payment_status', 'paid')
            ->where(fn ($q) => $q->whereNull('payment_method')->orWhere('payment_method', '!=', 'vnpay'))
            ->with(['tour:id,title', 'customers:id,booking_id,full_name,phone,date_of_birth'])
            ->orderBy('tour_id')->orderBy('id')
            ->get(['id', 'tour_id', 'booking_code', 'participants', 'status'])
            ->map(fn ($order) => [
                'tour_id' => (int) $order->tour_id,
                'title' => $order->tour?->title ?? 'Tour #'.$order->tour_id,
                'booking_code' => $order->booking_code,
                'participants' => (int) $order->participants,
                'status' => $order->status,
                'people' => $order->customers->map(fn ($person) => [
                    'full_name' => $person->full_name,
                    'phone' => $person->phone,
                    'date_of_birth' => $person->date_of_birth?->toDateString(),
                ]),
            ]);
        return response()->json(['success' => true, 'data' => $orders])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        try {
            // Keep the original endpoint available for older single-contact clients.
            $manifest = $request->routeIs('bookings.passengers');
            $validator = Validator::make($request->all(), [
                'tour_id' => 'required|exists:tours,id',
                'selected_hotel_id' => 'nullable|exists:hotels,id',
                'participants' => 'required|integer|min:1|max:10',
                'total_price' => 'nullable|numeric|min:0',
                'payment_method' => 'nullable|in:office,vnpay,sepay',
                'departure_date' => 'nullable|date_format:Y-m-d',
                'special_requests' => 'nullable|string',
                'notes' => 'nullable|string',
                'customers' => 'required|array|list|min:1|max:10',
                'customers.*' => $manifest ? 'array:full_name,email,phone,date_of_birth' : 'array',
                'customers.*.full_name' => 'required|string|max:255',
                'customers.*.email' => 'required|email|max:191',
                'customers.*.phone' => 'required|string|max:20',
                'customers.*.date_of_birth' => $manifest ? 'nullable|date_format:Y-m-d|before_or_equal:today' : 'nullable|date',
                'customers.*.gender' => 'nullable|in:male,female,other',
                'customers.*.nationality' => 'nullable|string|max:100',
                'customers.*.passport_number' => 'nullable|string|max:50',
                'customers.*.passport_expiry' => 'nullable|date',
                'customers.*.emergency_contact_name' => 'nullable|string|max:255',
                'customers.*.emergency_contact_phone' => 'nullable|string|max:20',
                'customers.*.dietary_requirements' => 'nullable|string',
                'customers.*.medical_conditions' => 'nullable|string',
            ]);

            $validator->after(function ($validator) use ($request, $manifest) {
                if ($validator->errors()->isNotEmpty()) return;
                $count = count($request->customers);
                if (($manifest || $count !== 1) && $count !== (int) $request->participants) {
                    $validator->errors()->add('customers', 'Danh sách hành khách phải khớp số người tham gia.');
                }
            });
            if ($validator->fails()) {
                \Log::error('Booking validation failed:', $validator->errors()->toArray());
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->has('departure_date')
                        ? 'Ngày khởi hành không hợp lệ.'
                        : ($validator->errors()->first('customers') ?: 'Kiểm tra thông tin đặt tour và từng hành khách.'),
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
            'payment_method' => $request->payment_method ?? 'office',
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

        $input = $request->validate([
            'action' => 'sometimes|in:collect,confirm,reject,complete',
            'reason' => 'nullable|string|max:500',
            'expected_status' => 'sometimes|string',
            'expected_payment_status' => 'sometimes|string',
            'expected_total' => 'sometimes|numeric',
            'status' => 'sometimes|in:pending,confirmed,cancelled,completed,refunded',
            'payment_status' => 'sometimes|in:pending,paid,failed,refunded',
        ]);
        $tourId = Booking::findOrFail($id)->tour_id;
        $change = DB::transaction(function () use ($id, $request, $input, $tourId) {
            $tour = Tour::lockForUpdate()->findOrFail($tourId);
            $booking = Booking::lockForUpdate()->findOrFail($id);
            $old = $booking->status;
            $payment = $booking->payment_status;
            if ($booking->holdDeadline()?->lte(now())) {
                return response()->json(['success' => false, 'message' => 'Đơn đã hết hạn giữ chỗ. Không thu thêm tiền hoặc xác nhận đơn này.'], 409);
            }
            $conflict = fn () => response()->json(['success' => false,
                'message' => 'Thao tác không còn hợp lệ. Hãy tải lại và kiểm tra đơn cùng trạng thái thanh toán.'], 409);
            if ($request->hasAny(['payment_method', 'payment_reference'])
                || ($input['expected_status'] ?? $old) !== $old
                || ($input['expected_payment_status'] ?? $payment) !== $payment
                || (float) ($input['expected_total'] ?? $booking->total_price) !== (float) $booking->total_price) {
                return $conflict();
            }

            // Accept old clients only when the requested fields describe one legal action.
            $action = $input['action'] ?? match ($input['status'] ?? $old) {
                $old => ($input['payment_status'] ?? null) === 'paid' ? 'collect' : null,
                'confirmed' => 'confirm', 'cancelled' => 'reject', 'completed' => 'complete',
                default => null,
            };
            if (!in_array($action, BookingApproval::actions($booking, $tour), true)) {
                return $conflict();
            }
            $new = match ($action) {
                'collect' => $old, 'confirm' => 'confirmed', 'reject' => 'cancelled', 'complete' => 'completed',
            };
            $newPayment = $action === 'collect' ? 'paid' : $payment;
            if (($input['status'] ?? $new) !== $new || ($input['payment_status'] ?? $newPayment) !== $newPayment) {
                return $conflict();
            }
            $reason = $action === 'reject' ? trim($input['reason'] ?? '') : null;
            if ($reason === '') {
                return response()->json(['success' => false, 'message' => 'Vui lòng nhập lý do từ chối.'], 422);
            }
            $booking->status = $new;
            $booking->payment_status = $newPayment;
            BookingApproval::record($booking, $request->user()->id, $action, $reason);
            $booking->save();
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

    public function cancel(Request $request, int $id): JsonResponse
    {
        $request->validate(['confirm' => 'required|accepted']);
        $owner = $request->user()->id;
        $tourId = Booking::byUser($owner)->findOrFail($id, ['tour_id'])->tour_id;
        $order = DB::transaction(function () use ($owner, $tourId, $id) {
            // Serialize against new reservations, office collection and admin decisions.
            Tour::lockForUpdate()->findOrFail($tourId);
            $booking = Booking::byUser($owner)->where('tour_id', $tourId)->lockForUpdate()->findOrFail($id);
            if (!$booking->canCustomerCancel()) {
                return null;
            }
            $booking->status = 'cancelled';
            $booking->saveOrFail();
            return $booking;
        }, 3);
        if (!$order) {
            return response()->json(['success' => false,
                'message' => 'Đơn không còn đủ điều kiện hủy. Chỉ có thể hủy đơn thanh toán trực tiếp chưa thu tiền và còn hạn giữ chỗ.'], 409);
        }

        // The cancelled status releases seats immediately. Mail failures must not undo it.
        \Log::info('Customer cancelled office booking', ['booking_id' => $id, 'user_id' => $owner]);
        try {
            $order->load(['customers', 'tour', 'selectedHotel', 'user']);
            $recipient = $order->customers->first()?->email ?: $order->user?->email;
            if ($recipient) {
                Mail::to($recipient)->send(new BookingStatusUpdateMail($order, true));
            }
        } catch (\Throwable $e) {
            \Log::warning('Customer cancellation email failed', ['booking_id' => $id]);
        }
        return response()->json(['success' => true, 'message' => 'Đã hủy đặt tour và trả chỗ.',
            'data' => ['id' => $order->id, 'status' => $order->status, 'can_cancel' => false, 'payment_hold' => null]]);
    }

    public function destroy($id)
    {
        Booking::findOrFail($id);
        return response()->json(['success' => false,
            'message' => 'Cần giữ lịch sử đặt tour. Hãy xử lý đơn theo trạng thái hiện tại.'], 409);
    }

    public function myBookings(Request $request)
    {
        $userId = $request->user()->id;

        $bookings = Booking::with(['tour', 'selectedHotel', 'customers', 'latestAttempt', 'reviewAttempt'])
                          ->byUser($userId)
                          ->orderBy('created_at', 'desc')->orderByDesc('id')
                          ->paginate($request->get('per_page', 10));
        Sepay::attachStates($bookings->getCollection());
        foreach ($bookings->getCollection() as $booking) {
            $booking->setAttribute('can_cancel', $booking->canCustomerCancel());
        }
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
            'expired_bookings' => Booking::byStatus('expired')->count(),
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

