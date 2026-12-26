<?php

namespace App\Http\Controllers;

use App\Models\Tour;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DestinationController extends Controller
{
    /**
     * GET /api/v1/destinations
     *
     * Group tours by destination, return top destinations with:
     *   - destination name
     *   - tour_count
     *   - min_price (giá thấp nhất trong destination đó)
     *   - image (ảnh đầu tiên của tour featured nhất trong group)
     *
     * Query params:
     *   ?limit=10 (default: 10)
     */
    public function index(Request $request)
    {
        $limit = (int) $request->get('limit', 10);

        // Aggregate by destination
        $aggregates = Tour::query()
            ->where('status', 'active')
            ->select('destination')
            ->selectRaw('COUNT(*) as tour_count')
            ->selectRaw('MIN(base_price) as min_price')
            ->groupBy('destination')
            ->orderByDesc('tour_count')
            ->limit($limit)
            ->get();

        // For each destination, fetch a representative image (first image of any featured tour, else first image of any tour)
        $result = $aggregates->map(function ($row) {
            $repTour = Tour::where('destination', $row->destination)
                ->where('status', 'active')
                ->orderByDesc('featured')
                ->orderByDesc('id')
                ->first();

            $images = $repTour && is_array($repTour->images) ? $repTour->images : [];
            $image = count($images) > 0 ? $images[0] : null;

            return [
                'destination' => $row->destination,
                'tour_count' => (int) $row->tour_count,
                'min_price' => (float) $row->min_price,
                'image' => $image,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }
}
