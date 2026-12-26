<?php

namespace App\Http\Controllers;

use App\Models\Tour;
use App\Models\Review;
use App\Models\User;
use App\Models\Category;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function aboutStats()
    {
        $ratings = Review::approved()->whereBetween('rating', [1, 5])
            ->selectRaw('COUNT(*) AS total, COUNT(CASE WHEN rating >= 4 THEN 1 END) AS positive')
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'customer_accounts' => User::users()->active()->count(),
                'destinations' => Tour::active()
                    ->selectRaw("COUNT(DISTINCT NULLIF(TRIM(destination), '')) AS total")
                    ->value('total'),
                'ratings' => (int) $ratings->total,
                'positive_ratings' => (int) $ratings->positive,
            ],
        ]);
    }

    /**
     * GET /api/v1/home
     *
     * Bundle data trang chủ trong 1 request:
     *   - categories (active)
     *   - featured_tours (limit 12)
     *   - top_destinations (top 6)
     *   - popular_tours_by_category (mỗi category 4 tour)
     */
    public function index(Request $request)
    {
        // 1. Categories (active, ordered)
        $categories = Category::where('status', 'active')
            ->orderBy('sort_order')
            ->get();

        // 2. Featured tours
        $featuredTours = Tour::with(['category', 'vehicle'])
            ->where('status', 'active')
            ->where('featured', true)
            ->orderByDesc('created_at')
            ->limit(12)
            ->get();

        // 3. Top destinations (group by destination, top 6 by count)
        $topDestinationsRaw = Tour::query()
            ->where('status', 'active')
            ->select('destination')
            ->selectRaw('COUNT(*) as tour_count')
            ->selectRaw('MIN(base_price) as min_price')
            ->groupBy('destination')
            ->orderByDesc('tour_count')
            ->limit(6)
            ->get();

        $topDestinations = $topDestinationsRaw->map(function ($row) {
            $repTour = Tour::where('destination', $row->destination)
                ->where('status', 'active')
                ->orderByDesc('featured')
                ->orderByDesc('id')
                ->first();
            $imgs = $repTour && is_array($repTour->images) ? $repTour->images : [];
            return [
                'destination' => $row->destination,
                'tour_count' => (int) $row->tour_count,
                'min_price' => (float) $row->min_price,
                'image' => count($imgs) > 0 ? $imgs[0] : null,
            ];
        });

        // 4. Popular tours by category (4 per active category)
        $popularByCategory = [];
        foreach ($categories as $cat) {
            $tours = Tour::with(['category', 'vehicle'])
                ->where('status', 'active')
                ->where('category_id', $cat->id)
                ->orderByDesc('featured')
                ->orderByDesc('available_slots')
                ->limit(4)
                ->get();
            if ($tours->count() > 0) {
                $popularByCategory[$cat->slug] = [
                    'category' => [
                        'id' => $cat->id,
                        'name' => $cat->name,
                        'slug' => $cat->slug,
                        'color' => $cat->color,
                    ],
                    'tours' => $tours,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'categories' => $categories,
                'featured_tours' => $featuredTours,
                'top_destinations' => $topDestinations,
                'popular_by_category' => $popularByCategory,
            ],
        ]);
    }
}
