<?php

namespace App\Http\Controllers;

use App\Models\Tour;
use App\Models\Category;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TourController extends Controller
{
    public function index(Request $request)
    {
        $query = Tour::with(['vehicle', 'category', 'hotels', 'creator'])
                    ->active();

        // Filter by category
        if ($request->has('category_id') && $request->category_id) {
            $query->byCategory($request->category_id);
        }

        // Filter by destination
        if ($request->has('destination') && $request->destination) {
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

        // Search by title or destination
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('destination', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Sort
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        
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

        $tours = $query->paginate($request->get('per_page', 12));

        return response()->json([
            'success' => true,
            'data' => $tours
        ]);
    }

    public function show($id)
    {
        $tour = Tour::with(['vehicle', 'category', 'hotels', 'creator', 'reviews.user'])
                    ->findOrFail($id);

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
            'available_slots' => 'required|integer|min:0',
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
            'created_by' => 'nullable|exists:users,id',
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
            'created_by' => $request->created_by ?? 1, // Use provided created_by or default to admin
        ]);

        // Attach hotels
        if ($request->has('hotel_ids') && is_array($request->hotel_ids) && count($request->hotel_ids) > 0) {
            $hotelData = [];
            foreach ($request->hotel_ids as $index => $hotelId) {
                $hotelData[$hotelId] = ['is_default' => $index === 0]; // First hotel is default
            }
            $tour->hotels()->attach($hotelData);
        }

        $tour->load(['vehicle', 'category', 'hotels', 'creator']);

        return response()->json([
            'success' => true,
            'message' => 'Tạo tour thành công',
            'data' => $tour
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $tour = Tour::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'destination' => 'required|string|max:255',
            'duration' => 'required|integer|min:1',
            'base_price' => 'required|numeric|min:0',
            'max_participants' => 'required|integer|min:1',
            'available_slots' => 'required|integer|min:0',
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
            'created_by' => 'nullable|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ',
                'errors' => $validator->errors()
            ], 422);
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

        $tour->load(['vehicle', 'category', 'hotels', 'creator']);

        return response()->json([
            'success' => true,
            'message' => 'Cập nhật tour thành công',
            'data' => $tour
        ]);
    }

    public function destroy($id)
    {
        $tour = Tour::findOrFail($id);
        $tour->delete();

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
}

