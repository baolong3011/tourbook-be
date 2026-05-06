<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Tour;
use App\Models\Hotel;
use App\Mail\BookingConfirmationMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $query = Booking::with(['user', 'tour', 'selectedHotel', 'customers']);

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
            $query->where('booking_date', '<=', $request->date_to);
        }

        $bookings = $query->orderBy('booking_date', 'desc')
                         ->paginate($request->get('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $bookings
        ]);
    }

    public function show($id)
    {
        $booking = Booking::with(['user', 'tour.vehicle', 'tour.category', 'selectedHotel', 'customers'])
                         ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $booking
        ]);
    }

    public function store(Request $request)
    {
        try {
            \Log::info('Booking request data:', $request->all());
            
            $validator = Validator::make($request->all(), [
            'tour_id' => 'required|exists:tours,id',
            'selected_hotel_id' => 'nullable|exists:hotels,id',
            'participants' => 'required|integer|min:1|max:10',
            'total_price' => 'nullable|numeric|min:0',
            'booking_date' => 'nullable|date',
            'departure_date' => 'nullable|date',
            'special_requests' => 'nullable|string',
            'notes' => 'nullable|string',
            'user_id' => 'nullable|integer',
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
                'message' => 'Dữ liệu không hợp lệ',
                'errors' => $validator->errors()
            ], 422);
        }

        $tour = Tour::findOrFail($request->tour_id);

        // Check available slots
        if ($tour->available_slots < $request->participants) {
            return response()->json([
                'success' => false,
                'message' => 'Không đủ chỗ trống cho tour này'
            ], 400);
        }

        // Calculate total price
        $totalPrice = $tour->base_price * $request->participants;
        
        if ($request->selected_hotel_id) {
            $hotel = Hotel::findOrFail($request->selected_hotel_id);
            $hotelPrice = $hotel->price_per_night * ($tour->duration - 1);
            $totalPrice += $hotelPrice;
        }

        // Generate booking code
        $bookingCode = 'TB' . date('Ymd') . strtoupper(Str::random(4));

        $booking = Booking::create([
            'booking_code' => $bookingCode,
            'user_id' => $request->user_id ?? 1, // Default to user ID 1 since auth is disabled
            'tour_id' => $request->tour_id,
            'selected_hotel_id' => $request->selected_hotel_id,
            'participants' => $request->participants,
            'total_price' => $request->total_price ?? $totalPrice, // Allow frontend to override
            'status' => 'pending',
            'payment_status' => 'pending',
            'booking_date' => $request->booking_date ?? now()->toDateString(),
            'departure_date' => $request->departure_date ?? $tour->departure_date,
            'special_requests' => $request->special_requests,
            'notes' => $request->notes,
        ]);

        // Create customer records
        foreach ($request->customers as $customerData) {
            $customerData['created_at'] = now();
            $booking->customers()->create($customerData);
        }

        // Update tour available slots
        $tour->decrement('available_slots', $request->participants);

        $booking->load(['user', 'tour', 'selectedHotel', 'customers']);

        \Log::info('Booking created successfully:', ['booking_id' => $booking->id]);

        // Send confirmation email AFTER response is returned to client
        // (avoid blocking the booking response on slow SMTP)
        $customerEmail = $request->customers[0]['email'] ?? null;
        if ($customerEmail) {
            $bookingId = $booking->id;
            app()->terminating(function () use ($customerEmail, $bookingId) {
                try {
                    $b = Booking::with(['user', 'tour', 'selectedHotel', 'customers'])->find($bookingId);
                    if ($b) {
                        Mail::to($customerEmail)->send(new BookingConfirmationMail($b));
                        \Log::info('Confirmation email sent to:', ['email' => $customerEmail]);
                    }
                } catch (\Exception $e) {
                    \Log::error('Failed to send confirmation email:', ['error' => $e->getMessage()]);
                }
            });
        }

        return response()->json([
            'success' => true,
            'message' => 'Đặt tour thành công. Email xác nhận sẽ được gửi trong giây lát!',
            'data' => $booking
        ], 201);
        } catch (\Exception $e) {
            \Log::error('Booking creation failed:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Có lỗi xảy ra khi tạo booking: ' . $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $booking = Booking::findOrFail($id);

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

        $booking->update($request->only([
            'status', 'payment_status', 'payment_method', 
            'payment_reference', 'notes'
        ]));

        // If booking is cancelled, restore available slots
        if ($request->status === 'cancelled' && $booking->status !== 'cancelled') {
            $booking->tour->increment('available_slots', $booking->participants);
        }

        $booking->load(['user', 'tour', 'selectedHotel', 'customers']);

        return response()->json([
            'success' => true,
            'message' => 'Cập nhật đặt tour thành công',
            'data' => $booking
        ]);
    }

    public function destroy($id)
    {
        $booking = Booking::findOrFail($id);
        
        // Restore available slots
        $booking->tour->increment('available_slots', $booking->participants);
        
        $booking->delete();

        return response()->json([
            'success' => true,
            'message' => 'Xóa đặt tour thành công'
        ]);
    }

    public function myBookings(Request $request)
    {
        // Vì đã tắt authentication, sử dụng user_id từ request hoặc mặc định là 1
        $userId = $request->get('user_id', 1);
        
        $bookings = Booking::with(['tour', 'selectedHotel', 'customers'])
                          ->byUser($userId)
                          ->orderBy('created_at', 'desc')
                          ->paginate($request->get('per_page', 10));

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

