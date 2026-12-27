<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\Tour;
use App\Models\Category;
use App\Models\Vehicle;
use App\Services\RecommenderClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TourController extends Controller
{
    public function __construct(private RecommenderClient $recommender)
    {
    }

    public function index(Request $request)
    {
        // category_id and durations accept several choices: "1,3" and "1-3,7-99".
        $request->validate([
            'search' => 'nullable|string|max:200',
            'destination' => 'nullable|string|max:200',
            'category_id' => ['nullable', 'regex:/^\d{1,9}(,\d{1,9}){0,19}$/D'],
            'durations' => ['nullable', 'regex:/^\d{1,3}-\d{1,3}(,\d{1,3}-\d{1,3}){0,9}$/D'],
            'price_min' => 'nullable|numeric',
            'price_max' => 'nullable|numeric',
            'duration_min' => 'nullable|numeric',
            'duration_max' => 'nullable|numeric',
            'sort' => 'nullable|string',
            'sort_by' => 'nullable|string',
            'sort_order' => ['nullable', 'regex:/^(asc|desc)$/iD'],
            'per_page' => 'nullable|integer|between:1,200',
        ]);
        $query = Tour::with(['vehicle', 'category', 'hotels', 'creator:id,name,avatar'])
                    ->active();

        // Filter by category
        if ($request->has('category_id') && $request->category_id) {
            $query->whereIn('category_id', explode(',', $request->category_id));
        }

        // Filter by destination
        if ($request->filled('destination')) {
            $query->byDestination($request->destination);
        }

        // Filter by featured
        if ($request->has('featured') && $request->featured) {
            $query->featured();
        }

        // Filter by available slots
        if ($request->has('available') && $request->available) {
            $query->available();
        }

        // Filter by price range
        if ($request->filled('price_min')) {
            $query->where('base_price', '>=', $request->price_min);
        }
        if ($request->filled('price_max')) {
            $query->where('base_price', '<=', $request->price_max);
        }

        // Filter by duration range
        if ($request->filled('duration_min')) {
            $query->where('duration', '>=', $request->duration_min);
        }
        if ($request->filled('duration_max')) {
            $query->where('duration', '<=', $request->duration_max);
        }
        if ($request->filled('durations')) {
            $query->where(function ($q) use ($request) {
                foreach (explode(',', $request->durations) as $range) {
                    $q->orWhereBetween('duration', array_map('intval', explode('-', $range)));
                }
            });
        }

        // Filter by minimum average rating
        if ($request->filled('rating_min')) {
            $request->validate(['rating_min' => 'numeric|between:0,5']);
            // The small margin keeps an exact average such as 4.36 from failing on rounding.
            $query->whereIn('id', Review::approved()->select('tour_id')->groupBy('tour_id')
                ->havingRaw('SUM(rating) >= ? * COUNT(rating)', [(float) $request->rating_min - 0.0001]));
        }

        // Search by title or destination
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('destination', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Sort — hỗ trợ 2 format:
        //  1) sort=price_asc | price_desc | duration | featured | created_at
        //  2) sort_by=price + sort_order=asc/desc (legacy)
        $sort = $request->get('sort');
        if ($sort) {
            switch ($sort) {
                case 'price_asc':
                    $query->orderBy('base_price', 'asc');
                    break;
                case 'price_desc':
                    $query->orderBy('base_price', 'desc');
                    break;
                case 'duration':
                    $query->orderBy('duration', 'asc');
                    break;
                case 'featured':
                    $query->orderBy('featured', 'desc')->orderBy('created_at', 'desc');
                    break;
                case 'created_at':
                default:
                    $query->orderBy('created_at', 'desc');
            }
        } else {
            // Legacy: sort_by + sort_order
            $sortBy = $request->input('sort_by') ?? 'created_at';
            $sortOrder = $request->input('sort_order') ?? 'desc';
            switch ($sortBy) {
                case 'price':
                    $query->orderBy('base_price', $sortOrder);
                    break;
                case 'duration':
                    $query->orderBy('duration', $sortOrder);
                    break;
                case 'departure_date':
                    $query->orderBy('departure_date', $sortOrder);
                    break;
                default:
                    $query->orderBy('created_at', $sortOrder);
            }
        }

        // Break ties consistently across separate page requests.
        $tours = $query->orderByDesc('tours.id')
            ->paginate((int) ($request->input('per_page') ?? 12));

        return response()->json([
            'success' => true,
            'data' => $tours
        ]);
    }

    public function availability(Request $request, $id)
    {
        $request->validate(['departure_date' => 'nullable|date_format:Y-m-d|after_or_equal:today']);
        $tour = Tour::findOrFail($id);
        $published = $tour->departure_date;
        $date = $request->departure_date ?? ($published && $published->gte(today())
            ? $published->toDateString() : today()->addDay()->toDateString());

        return response()->json(['success' => true, 'data' => [
            'id' => $tour->id,
            'title' => $tour->title,
            'departure_date' => $date,
            'available_slots' => $tour->remainingSlots($date),
        ]])->header('Cache-Control', 'no-store');
    }

    public function show($id)
    {
        $admin = request()->is('api/v1/admin/*');
        $tour = Tour::with(['vehicle', 'category', 'hotels', 'creator:id,name,avatar',
            'reviews' => fn ($q) => $q->when(!$admin, fn ($reviews) => $reviews->approved())
                ->with('user:id,name,avatar'),
        ])->findOrFail($id);
        if (!$admin) {
            $tour->reviews->makeHidden('booking_id');
        }

        return response()->json([
            'success' => true,
            'data' => $tour
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'destination' => 'required|string|max:255',
            'duration' => 'required|integer|min:1',
            'base_price' => 'required|numeric|min:0',
            'max_participants' => 'required|integer|min:1',
            'available_slots' => 'required|integer|min:0|lte:max_participants',
            'images' => 'nullable|array',
            'highlights' => 'nullable|array',
            'itinerary' => 'nullable|array',
            'departure_date' => 'required|date|after:today',
            'return_date' => 'required|date|after:departure_date',
            'vehicle_id' => 'required|exists:vehicles,id',
            'category_id' => 'required|exists:categories,id',
            'hotel_ids' => 'nullable|array',
            'hotel_ids.*' => 'exists:hotels,id',
            'featured' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ',
                'errors' => $validator->errors()
            ], 422);
        }

        $tour = Tour::create([
            'title' => $request->title,
            'description' => $request->description,
            'destination' => $request->destination,
            'duration' => $request->duration,
            'base_price' => $request->base_price,
            'max_participants' => $request->max_participants,
            'available_slots' => $request->available_slots,
            'images' => $request->images ?? [],
            'highlights' => $request->highlights ?? [],
            'itinerary' => $request->itinerary ?? [],
            'departure_date' => $request->departure_date,
            'return_date' => $request->return_date,
            'vehicle_id' => $request->vehicle_id,
            'category_id' => $request->category_id,
            'featured' => $request->featured ?? false,
            'created_by' => $request->user()->id,
        ]);

        // Attach hotels
        if ($request->has('hotel_ids') && is_array($request->hotel_ids) && count($request->hotel_ids) > 0) {
            $hotelData = [];
            foreach ($request->hotel_ids as $index => $hotelId) {
                $hotelData[$hotelId] = ['is_default' => $index === 0]; // First hotel is default
            }
            $tour->hotels()->attach($hotelData);
        }

        $tour->load(['vehicle', 'category', 'hotels', 'creator:id,name,avatar']);

        // Phase 8: tự động sinh semantic embedding (fire-and-forget, không block).
        $this->recommender->triggerEmbedding($tour->id);

        return response()->json([
            'success' => true,
            'message' => 'Tạo tour thành công',
            'data' => $tour
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'destination' => 'required|string|max:255',
            'duration' => 'required|integer|min:1',
            'base_price' => 'required|numeric|min:0',
            'max_participants' => 'required|integer|min:1',
            'available_slots' => 'required|integer|min:0|lte:max_participants',
            'images' => 'nullable|array',
            'highlights' => 'nullable|array',
            'itinerary' => 'nullable|array',
            'departure_date' => 'required|date',
            'return_date' => 'required|date|after:departure_date',
            'vehicle_id' => 'required|exists:vehicles,id',
            'category_id' => 'required|exists:categories,id',
            'hotel_ids' => 'nullable|array',
            'hotel_ids.*' => 'exists:hotels,id',
            'featured' => 'boolean',
            'status' => 'in:active,inactive,cancelled,full',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ',
                'errors' => $validator->errors()
            ], 422);
        }

        $tour = DB::transaction(function () use ($request, $id) {
            $tour = Tour::lockForUpdate()->findOrFail($id);
            $overbooked = $tour->bookings()->occupying()
                ->where('departure_date', '>=', today()->toDateString())
                ->selectRaw('DATE(departure_date) AS travel_day')
                ->groupByRaw('DATE(departure_date)')
                ->havingRaw('SUM(participants) > ?', [(int) $request->available_slots])
                ->exists();
            if ($overbooked) {
                throw ValidationException::withMessages([
                    'available_slots' => ['Số chỗ mỗi ngày không thể thấp hơn số khách đã đặt.'],
                ]);
            }

            $tour->update([
                'title' => $request->title,
                'description' => $request->description,
                'destination' => $request->destination,
                'duration' => $request->duration,
                'base_price' => $request->base_price,
                'max_participants' => $request->max_participants,
                'available_slots' => $request->available_slots,
                'images' => $request->images ?? $tour->images,
                'highlights' => $request->highlights ?? $tour->highlights,
                'itinerary' => $request->itinerary ?? $tour->itinerary,
                'departure_date' => $request->departure_date,
                'return_date' => $request->return_date,
                'vehicle_id' => $request->vehicle_id,
                'category_id' => $request->category_id,
                'featured' => $request->featured ?? $tour->featured,
                'status' => $request->status ?? $tour->status,
            ]);

            // Update hotels
            if ($request->has('hotel_ids')) {
                $tour->hotels()->detach();
                if (is_array($request->hotel_ids)) {
                    $hotelData = [];
                    foreach ($request->hotel_ids as $index => $hotelId) {
                        $hotelData[$hotelId] = ['is_default' => $index === 0];
                    }
                    $tour->hotels()->attach($hotelData);
                }
            }

            return $tour;
        }, 3);

        $tour->load(['vehicle', 'category', 'hotels', 'creator:id,name,avatar']);

        // Phase 8: re-sinh embedding chỉ khi field text thay đổi (tiết kiệm API call).
        $textFieldsChanged = $tour->wasChanged([
            'title', 'description', 'destination', 'highlights', 'category_id', 'duration',
        ]);
        if ($textFieldsChanged) {
            $this->recommender->triggerEmbedding($tour->id);
        }

        return response()->json([
            'success' => true,
            'message' => 'Cập nhật tour thành công',
            'data' => $tour
        ]);
    }

    public function destroy($id)
    {
        // The same lock as booking, so an order cannot appear between the check and the removal.
        $deleted = DB::transaction(function () use ($id) {
            $tour = Tour::lockForUpdate()->findOrFail($id);
            $open = $tour->bookings()->whereIn('status', ['pending', 'confirmed'])
                ->where(fn ($q) => $q->occupying()->orWhereHas('reviewAttempt'))->exists();

            return !$open && $tour->delete();
        }, 3);
        if (!$deleted) {
            return response()->json([
                'success' => false,
                'message' => 'Tour đang có đơn chưa hoàn tất nên chưa thể xóa. Hãy chuyển tour sang ngừng hoạt động để dừng nhận đơn mới.',
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Xóa tour thành công'
        ]);
    }

    public function featured()
    {
        $tours = Tour::with(['vehicle', 'category', 'hotels'])
                    ->featured()
                    ->active()
                    ->available()
                    ->orderBy('created_at', 'desc')
                    ->limit(6)
                    ->get();

        return response()->json([
            'success' => true,
            'data' => $tours
        ]);
    }

    /**
     * GET /api/v1/tours/{id}/related
     * Tour tương tự: cùng category, khác id, status active.
     * Query: ?limit=4 (default 4)
     */
    public function related(Request $request, $id)
    {
        $tour = Tour::findOrFail($id);
        $limit = (int) $request->get('limit', 4);

        $tours = Tour::with(['vehicle', 'category', 'hotels'])
            ->where('category_id', $tour->category_id)
            ->where('id', '!=', $tour->id)
            ->where('status', 'active')
            ->orderByDesc('featured')
            ->orderByDesc('available_slots')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $tours,
        ]);
    }

    /**
     * GET /api/v1/tours/search/suggestions?q=phu
     * Autocomplete: trả về destinations + tours match.
     */
    public function suggestions(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        if (mb_strlen($q) < 1) {
            return response()->json([
                'success' => true,
                'data' => ['destinations' => [], 'tours' => []],
            ]);
        }

        $like = "%{$q}%";

        // Distinct destinations match
        $destinations = Tour::query()
            ->where('status', 'active')
            ->where('destination', 'like', $like)
            ->select('destination')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('destination')
            ->orderByDesc('count')
            ->limit(5)
            ->get()
            ->map(fn($row) => [
                'name' => $row->destination,
                'count' => (int) $row->count,
            ]);

        // Tours match by title
        $tours = Tour::query()
            ->where('status', 'active')
            ->where('title', 'like', $like)
            ->select('id', 'title', 'destination', 'base_price', 'images', 'duration')
            ->orderByDesc('featured')
            ->limit(5)
            ->get()
            ->map(function ($t) {
                $imgs = is_array($t->images) ? $t->images : [];
                return [
                    'id' => $t->id,
                    'title' => $t->title,
                    'destination' => $t->destination,
                    'base_price' => (float) $t->base_price,
                    'duration' => $t->duration,
                    'image' => count($imgs) > 0 ? $imgs[0] : null,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'destinations' => $destinations,
                'tours' => $tours,
            ],
        ]);
    }
}

