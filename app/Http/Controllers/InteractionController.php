<?php

namespace App\Http\Controllers;

use App\Models\Interaction;
use App\Models\Tour;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Track hành vi user → feed cho Recommendation System.
 *
 * Endpoint chính: POST /api/v1/interactions/track
 */
class InteractionController extends Controller
{
    /**
     * Ghi nhận 1 interaction.
     *
     * Body:
     *   tour_id          (required, int) — id tour
     *   interaction_type (required, enum) — view|search_click|favorite|unfavorite
     *   meta             (optional, object) — keyword, source page, etc.
     */
    public function track(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tour_id'          => 'required|integer|exists:tours,id',
            'interaction_type' => 'required|string|in:view,search_click,favorite,unfavorite',
            'meta'             => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ',
                'errors'  => $validator->errors(),
            ], 422);
        }

        // Throttle: không log liên tiếp cùng (user, tour, type) trong 5 giây
        // → tránh spam khi user reload trang nhiều lần
        $recent = Interaction::where('user_id', $request->user()->id)
            ->where('tour_id', $request->tour_id)
            ->where('interaction_type', $request->interaction_type)
            ->where('created_at', '>=', now()->subSeconds(5))
            ->exists();

        if ($recent) {
            return response()->json([
                'success' => true,
                'message' => 'Throttled (đã log gần đây)',
                'skipped' => true,
            ]);
        }

        $interaction = Interaction::track(
            (int) $request->user()->id,
            (int) $request->tour_id,
            $request->interaction_type,
            $request->meta
        );

        return response()->json([
            'success' => true,
            'data'    => [
                'id'               => $interaction->id,
                'interaction_type' => $interaction->interaction_type,
                'weight'           => $interaction->weight,
            ],
        ]);
    }

    /** Lấy lịch sử interaction của 1 user (dùng cho debug + admin) */
    public function userHistory(Request $request, int $userId)
    {
        abort_unless($request->user()->id === $userId || $request->user()->is_admin, 403);
        $limit = min((int) $request->get('limit', 50), 200);

        $interactions = Interaction::with('tour:id,title,destination')
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $interactions,
            'count'   => $interactions->count(),
        ]);
    }

    /** Stats overview (admin xem) */
    public function stats()
    {
        $stats = [
            'total_interactions'   => Interaction::count(),
            'unique_users'         => Interaction::distinct('user_id')->count('user_id'),
            'unique_tours'         => Interaction::distinct('tour_id')->count('tour_id'),
            'by_type'              => Interaction::selectRaw('interaction_type, COUNT(*) as count')
                ->groupBy('interaction_type')
                ->pluck('count', 'interaction_type'),
            'last_24h'             => Interaction::where('created_at', '>=', now()->subDay())->count(),
        ];

        return response()->json([
            'success' => true,
            'data'    => $stats,
        ]);
    }
}
