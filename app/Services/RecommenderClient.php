<?php

namespace App\Services;

use App\Models\Tour;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * HTTP client gọi Python Recommender Service (port 8001).
 *
 * Đặc tính:
 * - Timeout 3s — không block UX nếu Python chậm
 * - Try/catch — silent fallback featured tours nếu service down
 * - Enrich response với images + status từ DB local
 */
class RecommenderClient
{
    private string $baseUrl;
    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = rtrim(config('app.recommender_url', 'http://127.0.0.1:8001'), '/');
        $this->timeout = (int) config('app.recommender_timeout', 3);
    }

    /**
     * Gợi ý K tour cho user.
     *
     * @return array{success: bool, data: array, method: string, user_profile?: array}
     */
    public function recommendFor(int $userId, int $k = 10, string $method = 'hybrid'): array
    {
        try {
            $response = Http::timeout($this->timeout)->withoutRedirecting()
                ->withToken(config('app.recommender_token'))
                ->acceptJson()
                ->get("{$this->baseUrl}/recommend", [
                    'user_id' => $userId,
                    'k'       => $k,
                    'method'  => $method,
                ]);

            if (!$response->successful()) {
                Log::warning('Recommender returned non-2xx', [
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                return $this->fallback($k, 'Recommender service error');
            }

            $payload = $response->json();
            if (empty($payload['success']) || !is_array($payload['data'] ?? null)) {
                return $this->fallback($k, 'Invalid recommender response');
            }

            return [
                'success' => true,
                'data'    => $this->enrichWithTourDetails($payload['data']),
                'method'  => $payload['method'] ?? $method,
                'user_profile' => $payload['user_profile'] ?? null,
                '_source' => 'recommender',
            ];
        } catch (\Throwable $e) {
            Log::warning('Recommender client failed: ' . $e->getMessage());
            return $this->fallback($k, 'Connection failed');
        }
    }

    /**
     * K tour tương tự với tour cho trước.
     */
    public function similarTours(int $tourId, int $k = 5): array
    {
        try {
            $response = Http::timeout($this->timeout)->withoutRedirecting()
                ->withToken(config('app.recommender_token'))
                ->acceptJson()
                ->get("{$this->baseUrl}/similar/{$tourId}", ['k' => $k]);

            if (!$response->successful()) {
                return $this->fallback($k, 'Similar tours failed');
            }

            $payload = $response->json();
            if (empty($payload['success']) || !is_array($payload['data'] ?? null)) {
                return $this->fallback($k, 'Invalid response');
            }

            return [
                'success' => true,
                'data'    => $this->enrichWithTourDetails($payload['data']),
                'tour_id' => $tourId,
                '_source' => 'recommender',
            ];
        } catch (\Throwable $e) {
            Log::warning('Similar tours failed: ' . $e->getMessage());
            return $this->fallback($k, 'Connection failed');
        }
    }

    /**
     * Phase 8 — Trigger sinh embedding cho 1 tour sau khi admin tạo/sửa.
     *
     * Fire-and-forget: timeout ngắn, không block UX, lỗi chỉ log không throw.
     * Recommender service xử lý async (BackgroundTask) nên return ngay.
     */
    public function triggerEmbedding(int $tourId): void
    {
        // Render only reads stored vectors. Never call a paid embedding service here.
        if (config('app.recommender_token')) {
            return;
        }
        try {
            Http::timeout(2)   // ngắn — server sẽ trả 202 ngay
                ->acceptJson()
                ->post("{$this->baseUrl}/embed/tour/{$tourId}");
        } catch (\Throwable $e) {
            // Không throw — embedding chỉ là "nice to have", không cản trở save tour.
            Log::info("Trigger embedding tour #{$tourId} failed (non-fatal): " . $e->getMessage());
        }
    }

    /**
     * Enrich response từ Python — thêm images, available_slots, category info, status.
     * Python trả về tour_id + title + base_price + duration, nhưng frontend cần
     * thêm images + status nữa.
     */
    private function enrichWithTourDetails(array $recommendations): array
    {
        if (empty($recommendations)) {
            return [];
        }

        $tourIds = array_column($recommendations, 'tour_id');
        $tours = Tour::whereIn('id', $tourIds)
            ->where('status', 'active')
            ->with(['category:id,name,color', 'vehicle:id,name'])
            ->get()
            ->keyBy('id');

        return array_values(array_filter(array_map(function ($rec) use ($tours) {
            $tour = $tours->get($rec['tour_id']);
            if (!$tour) {
                return null; // tour đã bị xoá / inactive → filter out
            }
            return array_merge($rec, [
                'id'              => $tour->id,
                'title'           => $tour->title,
                'description'     => $tour->description ? mb_substr($tour->description, 0, 200) : null,
                'destination'     => $tour->destination,
                'duration'        => $tour->duration,
                'base_price'      => (float) $tour->base_price,
                'images'          => $tour->images ?? [],
                'available_slots' => $tour->available_slots,
                'max_participants' => $tour->max_participants,
                'featured'        => (bool) $tour->featured,
                'category'        => $tour->category ? [
                    'id'    => $tour->category->id,
                    'name'  => $tour->category->name,
                    'color' => $tour->category->color,
                ] : null,
            ]);
        }, $recommendations)));
    }

    /**
     * Fallback: featured tours khi Python service không phản hồi.
     */
    private function fallback(int $k, string $reason = 'unknown'): array
    {
        $tours = Tour::where('status', 'active')
            ->orderByDesc('featured')
            ->orderByDesc('available_slots')
            ->limit($k)
            ->with(['category:id,name,color'])
            ->get()
            ->map(function ($t) {
                return [
                    'tour_id'    => $t->id,
                    'id'         => $t->id,
                    'title'      => $t->title,
                    'description' => $t->description ? mb_substr($t->description, 0, 200) : null,
                    'destination' => $t->destination,
                    'duration'   => $t->duration,
                    'base_price' => (float) $t->base_price,
                    'images'     => $t->images ?? [],
                    'available_slots' => $t->available_slots,
                    'max_participants' => $t->max_participants,
                    'featured'   => (bool) $t->featured,
                    'category'   => $t->category ? [
                        'id'    => $t->category->id,
                        'name'  => $t->category->name,
                        'color' => $t->category->color,
                    ] : null,
                    'score'      => 0.5,
                    'reason'     => 'Tour nổi bật',
                ];
            })
            ->toArray();

        return [
            'success' => true,
            'data'    => $tours,
            '_source' => 'fallback',
            '_fallback_reason' => $reason,
        ];
    }
}
