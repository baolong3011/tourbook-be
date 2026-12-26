<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use App\Models\Concerns\SerializesDatesLocally;
class Tour extends Model
{
    use HasFactory, SerializesDatesLocally;

    protected $fillable = [
        'title',
        'description',
        'destination',
        'duration',
        'base_price',
        'max_participants',
        'available_slots',
        'images',
        'highlights',
        'itinerary',
        'departure_date',
        'return_date',
        'vehicle_id',
        'category_id',
        'featured',
        'status',
        'created_by',
    ];

    protected $casts = [
        'images' => 'array',
        'highlights' => 'array',
        'itinerary' => 'array',
        'departure_date' => 'date',
        'return_date' => 'date',
        'base_price' => 'decimal:2',
        'featured' => 'boolean',
    ];

    // Relationships
    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function hotels()
    {
        return $this->belongsToMany(Hotel::class, 'tour_hotels')
                    ->withPivot('is_default');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    // available_slots is the operator's allocation for each departure, not a shared balance.
    public function remainingSlots(string $date): int
    {
        if ($this->status !== 'active') {
            return 0;
        }

        $taken = $this->bookings()->occupying()->whereDate('departure_date', $date)->sum('participants');
        return max(0, min($this->max_participants, $this->available_slots) - $taken);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeFeatured($query)
    {
        return $query->where('featured', true);
    }

    public function scopeByCategory($query, $categoryId)
    {
        return $query->where('category_id', $categoryId);
    }

    public function scopeByDestination($query, $destination)
    {
        return $query->where('destination', 'like', "%{$destination}%");
    }

    public function scopeAvailable($query)
    {
        return $query->where('available_slots', '>', 0);
    }

    // Accessors
    public function getFormattedPriceAttribute()
    {
        return number_format($this->base_price, 0, ',', '.') . ' VNĐ';
    }

    public function getDurationTextAttribute()
    {
        return $this->duration . ' ngày ' . ($this->duration - 1) . ' đêm';
    }

    public function getDefaultHotelAttribute()
    {
        return $this->hotels()->wherePivot('is_default', true)->first();
    }
}

