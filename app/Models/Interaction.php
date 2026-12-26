<?php

namespace App\Models;

use App\Models\Concerns\SerializesDatesLocally;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int    $user_id
 * @property int    $tour_id
 * @property string $interaction_type
 * @property float  $weight
 * @property array  $meta
 */
class Interaction extends Model
{
    use HasFactory, SerializesDatesLocally;

    protected $table = 'user_interactions';

    protected $fillable = [
        'user_id',
        'tour_id',
        'interaction_type',
        'weight',
        'meta',
    ];

    protected $casts = [
        'meta'   => 'array',
        'weight' => 'float',
    ];

    /** Trọng số mặc định cho mỗi loại interaction */
    public const WEIGHTS = [
        'view'         => 1.0,
        'search_click' => 1.5,
        'favorite'     => 3.0,
        'unfavorite'   => -3.0,  // negative để cancel favorite ra khỏi profile
        'booking'      => 5.0,
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }

    /** Helper tạo interaction nhanh (auto-set weight) */
    public static function track(int $userId, int $tourId, string $type, ?array $meta = null): self
    {
        return self::create([
            'user_id'          => $userId,
            'tour_id'          => $tourId,
            'interaction_type' => $type,
            'weight'           => self::WEIGHTS[$type] ?? 1.0,
            'meta'             => $meta,
        ]);
    }
}
