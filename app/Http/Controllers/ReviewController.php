<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    private const CONTENT = [
        'rating' => 'required|numeric|integer|between:1,5',
        'title' => 'nullable|string|max:255',
        'comment' => 'required|string|max:2000',
    ];
    private const ADMIN_RELATIONS = ['user:id,name,email', 'tour:id,title', 'booking:id,booking_code'];

    public function myReviews(Request $request)
    {
        $userId = $request->user()->id;
        $reviews = Review::with(['tour', 'booking' => fn ($q) => $q->where('user_id', $userId)])
                        ->where('user_id', $userId)
                        ->orderBy('created_at', 'desc')
                        ->get();

        return response()->json([
            'success' => true,
            'data' => $reviews,
        ]);
    }

    public function tourReviews(Request $request, int $tourId)
    {
        $request->merge(['tour_id' => $tourId]);
        return $this->index($request);
    }

    public function index(Request $request)
    {
        $admin = $request->is('api/v1/admin/*');
        $filters = $request->validate([
            'tour_id' => 'nullable|integer|min:1',
            'rating' => 'nullable|integer|between:1,5',
            'per_page' => 'nullable|integer|between:1,100',
        ] + ($admin ? ['status' => 'nullable|string|in:pending,approved,rejected'] : []));

        $query = $admin
            ? Review::with(self::ADMIN_RELATIONS)
            : Review::with(['user:id,name,avatar', 'tour'])->approved();
        foreach (['tour_id', 'rating', 'status'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        $reviews = $query->orderByDesc('created_at')->orderByDesc('id')
                        ->paginate((int) ($filters['per_page'] ?? 10));
        if (!$admin) {
            $reviews->getCollection()->makeHidden('booking_id');
        }

        return response()->json([
            'success' => true,
            'data' => $reviews
        ]);
    }

    public function show($id)
    {
        $review = Review::with(self::ADMIN_RELATIONS)->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $review
        ]);
    }

    public function store(Request $request)
    {
        // The order decides the tour. Older apps still send tour_id, which must then match.
        $data = $request->validate([
            'booking_id' => 'required|integer',
            'tour_id' => 'nullable|integer',
        ] + self::CONTENT);

        return DB::transaction(function () use ($request, $data) {
            // Locking the order makes two simultaneous submissions wait for each other.
            $booking = Booking::where('user_id', $request->user()->id)->lockForUpdate()->find($data['booking_id']);
            if (!$booking || (isset($data['tour_id']) && (int) $data['tour_id'] !== (int) $booking->tour_id)) {
                return $this->refuse(404, 'Không tìm thấy đơn đặt tour của bạn.');
            }
            if (Review::where('booking_id', $booking->id)->exists()) {
                return $this->refuse(409, 'Bạn đã đánh giá chuyến đi này rồi.');
            }
            if (!$booking->tripCompleted()) {
                return $this->refuse(422, 'Chỉ đánh giá được sau khi chuyến đi đã hoàn thành.');
            }

            $review = Review::create([
                'user_id' => $booking->user_id,
                'tour_id' => $booking->tour_id,
                'booking_id' => $booking->id,
                'rating' => $data['rating'],
                'title' => $data['title'] ?? null,
                'comment' => $data['comment'],
                'images' => [],
                'status' => 'pending',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Đánh giá đã được gửi, chờ duyệt',
                'data' => $review
            ], 201);
        });
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate(self::CONTENT);

        return DB::transaction(function () use ($request, $data, $id) {
            $review = Review::where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($id);
            $review->update([
                'rating' => $data['rating'],
                'title' => array_key_exists('title', $data) ? $data['title'] : $review->title,
                'comment' => $data['comment'],
                'status' => 'pending', // Changed words need a new approval
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Đã cập nhật, đánh giá sẽ được duyệt lại',
                'data' => $review
            ]);
        });
    }

    public function destroy($id)
    {
        $review = Review::when(!request()->is('api/v1/admin/*'), fn ($q) => $q->where('user_id', auth()->id()))
                        ->findOrFail($id);
        
        $review->delete();

        return response()->json([
            'success' => true,
            'message' => 'Xóa đánh giá thành công'
        ]);
    }

    // Admins decide whether a review is public. They never change the customer's words or stars.
    public function moderate(Request $request, $id)
    {
        $data = $request->validate([
            'status' => 'required|string|in:approved,rejected',
            // What the admin is reading. Taking a review down never depends on it.
            'rating' => 'required_if:status,approved|nullable|numeric|integer',
            'title' => 'nullable|string',
            'comment' => 'required_if:status,approved|nullable|string',
        ]);

        return DB::transaction(function () use ($data, $id) {
            $review = Review::lockForUpdate()->findOrFail($id);
            if ($data['status'] === 'approved') {
                // The customer may have edited it after the admin opened the list.
                if ($review->rating === null || (int) $review->rating !== (int) $data['rating']
                    || trim((string) $review->title) !== trim((string) ($data['title'] ?? ''))
                    || trim((string) $review->comment) !== trim((string) $data['comment'])) {
                    return $this->refuse(409, 'Khách vừa sửa đánh giá này. Vui lòng tải lại để đọc nội dung mới.');
                }
                $booking = $review->booking;
                if (!$booking?->tripCompleted() || (int) $booking->user_id !== (int) $review->user_id
                    || (int) $booking->tour_id !== (int) $review->tour_id) {
                    return $this->refuse(422, 'Không duyệt được: đơn đặt tour không khớp hoặc chuyến đi chưa hoàn thành.');
                }
            }
            $review->update(['status' => $data['status']]);
            $review->unsetRelation('booking');

            return response()->json([
                'success' => true,
                'message' => $data['status'] === 'approved' ? 'Đã duyệt đánh giá' : 'Đã từ chối đánh giá',
                'data' => $review
            ]);
        });
    }

    private function refuse(int $status, string $message)
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
