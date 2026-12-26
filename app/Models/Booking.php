<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use App\Models\Concerns\SerializesDatesLocally;
class Booking extends Model
{
    use HasFactory, SerializesDatesLocally;

    protected $fillable = [
        'booking_code',
        'user_id',
        'tour_id',
        'selected_hotel_id',
        'participants',
        'total_price',
        'status',
        'payment_status',
        'payment_method',
        'payment_reference',
        'booking_date',
        'departure_date',
        'return_date',
        'special_requests',
        'notes',
    ];

    protected $casts = [
        'total_price' => 'decimal:2',
        'booking_date' => 'datetime',
        'departure_date' => 'date',
        'return_date' => 'date',
    ];

    protected function bookingDate(): Attribute
    {
        return Attribute::get(function ($value, array $attributes) {
            $date = $value === null ? null : $this->asDateTime($value);

            // Older TB orders stored only a date, sometimes derived from UTC on the web.
            if ($date?->isStartOfDay() && str_starts_with($attributes['booking_code'] ?? '', 'TB')) {
                $created = $this->created_at;
                if ($created && ($date->isSameDay($created) || $date->toDateString() === $created->copy()->utc()->toDateString())) {
                    return $created;
                }
            }

            return $date;
        })->withoutObjectCaching();
    }

    // Relationships
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tour()
    {
        return $this->belongsTo(Tour::class);
    }

    public function selectedHotel()
    {
        return $this->belongsTo(Hotel::class, 'selected_hotel_id');
    }

    public function customers()
    {
        return $this->hasMany(BookingCustomer::class);
    }

    public function review()
    {
        return $this->hasOne(Review::class);
    }

    // Scopes
    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeByPaymentStatus($query, $paymentStatus)
    {
        return $query->where('payment_status', $paymentStatus);
    }

    public function scopeByUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public const SEPAY_HOLD_MINUTES = 15;

    public function sepayDeadline(): \Illuminate\Support\Carbon
    {
        return $this->created_at->copy()->addMinutes(self::SEPAY_HOLD_MINUTES);
    }

    public function scopeOccupying($query)
    {
        return $query->whereNotIn('status', ['cancelled', 'refunded'])
            ->where(function ($q) {
                $q->whereNull('payment_method')->orWhereNotIn('payment_method', ['vnpay', 'sepay'])
                    ->orWhere('payment_status', 'paid')
                    ->orWhere(fn ($s) => $s->where('payment_method', 'sepay')
                        ->where('payment_status', 'pending')
                        ->where('bookings.created_at', '>', now()->subMinutes(self::SEPAY_HOLD_MINUTES)))
                    ->orWhereHas('attempts', fn ($a) => $a->where('state', 'pending')->where('expires_at', '>', now()));
            });
    }

    public function attempts()
    {
        return $this->hasMany(VnpayAttempt::class);
    }

    public function latestAttempt()
    {
        return $this->hasOne(VnpayAttempt::class)->latestOfMany();
    }

    public function reviewAttempt()
    {
        // An older QR can receive a late payment after a new QR was issued.
        return $this->hasOne(VnpayAttempt::class)->where('state', 'review')->orderByDesc('id');
    }

    public function scopeRecent($query, $days = 30)
    {
        return $query->where('booking_date', '>=', now()->subDays($days));
    }

    // Accessors
    public function getFormattedTotalPriceAttribute()
    {
        return number_format($this->total_price, 0, ',', '.') . ' VNĐ';
    }

    public function getStatusTextAttribute()
    {
        $statuses = [
            'pending' => 'Chờ xác nhận',
            'confirmed' => 'Đã xác nhận',
            'cancelled' => 'Đã hủy',
            'completed' => 'Hoàn thành',
            'refunded' => 'Đã hoàn tiền',
        ];

        return $statuses[$this->status] ?? $this->status;
    }

    public function getPaymentStatusTextAttribute()
    {
        $statuses = [
            'pending' => 'Chờ thanh toán',
            'paid' => 'Đã thanh toán',
            'failed' => 'Thanh toán thất bại',
            'refunded' => 'Đã hoàn tiền',
        ];

        return $statuses[$this->payment_status] ?? $this->payment_status;
    }
}

