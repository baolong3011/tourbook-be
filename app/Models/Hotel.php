<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use App\Models\Concerns\SerializesDatesLocally;
class Hotel extends Model
{
    use HasFactory, SerializesDatesLocally;

    protected $fillable = [
        'name',
        'rating',
        'price_per_night',
        'image',
        'description',
        'location',
        'address',
        'amenities',
        'contact_phone',
        'contact_email',
        'status',
    ];

    protected $casts = [
        'amenities' => 'array',
        'price_per_night' => 'decimal:2',
    ];

    // Relationships
    public function tours()
    {
        return $this->belongsToMany(Tour::class, 'tour_hotels')
                    ->withPivot('is_default');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'selected_hotel_id');
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeByRating($query, $rating)
    {
        return $query->where('rating', $rating);
    }

    public function scopeByLocation($query, $location)
    {
        return $query->where('location', 'like', "%{$location}%");
    }

    public function scopePriceRange($query, $minPrice, $maxPrice)
    {
        return $query->whereBetween('price_per_night', [$minPrice, $maxPrice]);
    }

    // Accessors
    public function getFormattedPriceAttribute()
    {
        return number_format($this->price_per_night, 0, ',', '.') . ' VNĐ/đêm';
    }

    public function getStarsAttribute()
    {
        return str_repeat('★', $this->rating) . str_repeat('☆', 5 - $this->rating);
    }
}

