<?php

namespace App\Http\Controllers;

use App\Services\RecommenderClient;
use Illuminate\Http\Request;

/**
 * Proxy endpoint cho Python Recommender Service.
 *
 * Endpoints:
 *   GET /api/v1/recommendations/me?k=10&method=hybrid
 *   GET /api/v1/tours/{id}/similar?k=5
 */
class RecommendationController extends Controller
{
    public function __construct(private RecommenderClient $recommender)
    {
    }

    /**
     * Gợi ý K tour cá nhân hóa cho user.
     *
     * Query params:
     *   k       (default 10) — số tour, max 50
     *   method  (default hybrid) — cbf | cf | hybrid | semantic | hybrid_semantic
     */
    public function forMe(Request $request)
    {
        $userId = $request->user()->id;
        $k = (int) $request->get('k', 10);
        $method = $request->get('method', 'hybrid');

        if ($k < 1 || $k > 50) {
            $k = 10;
        }
        if (!in_array($method, ['cbf', 'cf', 'hybrid', 'semantic', 'hybrid_semantic'], true)) {
            $method = 'hybrid';
        }

        $result = $this->recommender->recommendFor($userId, $k, $method);
        return response()->json($result);
    }

    /**
     * K tour tương tự với 1 tour cho trước.
     */
    public function similar(int $tourId, Request $request)
    {
        $k = (int) $request->get('k', 5);
        if ($k < 1 || $k > 20) {
            $k = 5;
        }

        $result = $this->recommender->similarTours($tourId, $k);
        return response()->json($result);
    }
}
