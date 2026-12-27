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
        // First saved passenger is the contact for the whole reservation.
        return $this->hasMany(BookingCustomer::class)->orderBy('booking_customers.id');
    }

    public function review()
    {
        return $this->hasOne(Review::class);
    }

    // Scopes
    public function scopeByStatus($query, $status)
    {
        return match ($status) {
            'expired' => $query->expiredHold(),
            'pending' => $query->where('status', 'pending')->withoutExpiredHold(),
            default => $query->where('status', $status),
        };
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
    public const OFFICE_HOLD_HOURS = 24;

    // Expiry is derived on every read, including when Render has been asleep.
    // Keep the stored approval and bank statuses unchanged for reconciliation.
    protected $appends = ['payment_hold', 'trip_phase'];

    public function sepayDeadline(): \Illuminate\Support\Carbon
    {
        $end = $this->created_at->copy()->addMinutes(self::SEPAY_HOLD_MINUTES);
        return $this->departure_date ? $end->min($this->departure_date->copy()->addDay()) : $end;
    }

    public function canCustomerCancel(): bool
    {
        return $this->payment_method === 'office'
            && $this->status === 'pending'
            && $this->payment_status === 'pending'
            && blank($this->payment_reference)
            && $this->departure_date?->gte(today())
            && $this->holdDeadline()?->isFuture();
    }

    public function holdDeadline(): ?\Illuminate\Support\Carbon
    {
        if ($this->status !== 'pending' || !in_array($this->payment_status, ['pending', 'failed'], true)
            || !$this->created_at) {
            return null;
        }
        if ($this->payment_method === 'sepay') {
            return $this->sepayDeadline();
        }
        if (!in_array($this->payment_method, ['office', '', null], true)) {
            return null;
        }
        $end = $this->created_at->copy()->addHours(self::OFFICE_HOLD_HOURS);
        $day = $this->departure_date?->copy()->startOfDay();
        if ($day && $day->isSameDay($this->created_at)) {
            $day->addDay();
        }
        return $day ? $end->min($day) : $end;
    }

    public function getPaymentHoldAttribute(): ?array
    {
        $end = $this->holdDeadline();
        $now = now();
        return $end ? ['expires_at' => $end->toIso8601String(), 'expired' => $end->lte($now),
            'server_time' => $now->toIso8601String()] : null;
    }

    // Last calendar day of the trip. Old orders without a return date use the tour's length.
    public function tripEnd(): ?\Illuminate\Support\Carbon
    {
        return $this->return_date ?? $this->departure_date?->copy()->addDays(max(0, ($this->tour?->duration ?? 1) - 1));
    }

    // Derived from dates so a sleeping server never leaves a trip in the wrong phase.
    public function getTripPhaseAttribute(): ?string
    {
        if ($this->status !== 'confirmed' || $this->payment_status !== 'paid' || !$this->departure_date
            || $this->payment_method === 'vnpay') {
            return null;
        }
        return match (true) {
            $this->departure_date->gt(today()) => 'upcoming',
            $this->tripEnd()->gte(today()) => 'ongoing',
            default => 'ended',
        };
    }

    // Only a real, finished and paid trip can be reviewed. VNPAY is a sandbox.
    public function tripCompleted(): bool
    {
        return $this->status === 'completed' && $this->payment_status === 'paid' && $this->payment_method !== 'vnpay';
    }

    // SQL equivalent of holdDeadline(), shared by availability, filters and reports.
    public function scopeExpiredHold($query)
    {
        $now = now();
        $day = $now->copy()->startOfDay();
        return $query->where('status', 'pending')->whereIn('payment_status', ['pending', 'failed'])
            ->whereNotNull('bookings.created_at')
            ->where(function ($methods) use ($now, $day) {
                $methods->where(fn ($s) => $s->whereNotNull('payment_method')->where('payment_method', 'sepay')
                    ->where(fn ($time) => $time->where('bookings.created_at', '<=', $now->copy()->subMinutes(self::SEPAY_HOLD_MINUTES))
                        ->orWhere(fn ($trip) => $trip->whereNotNull('departure_date')->where('departure_date', '<', $day))))
                    ->orWhere(fn ($office) => $office
                        ->where(fn ($m) => $m->whereNull('payment_method')->orWhereIn('payment_method', ['', 'office']))
                        ->where(fn ($time) => $time->where('bookings.created_at', '<=', $now->copy()->subHours(self::OFFICE_HOLD_HOURS))
                            ->orWhere(fn ($trip) => $trip->whereNotNull('departure_date')->where('departure_date', '<', $day))
                            ->orWhere(fn ($trip) => $trip->whereNotNull('departure_date')->whereDate('departure_date', $day)
                                ->where('bookings.created_at', '<', $day))));
            });
    }

    public function scopeWithoutExpiredHold($query)
    {
        return $query->whereNot(fn ($expired) => $expired->expiredHold());
    }

    public function scopeOccupying($query)
    {
        return $query->whereNotIn('status', ['cancelled', 'refunded'])
            ->withoutExpiredHold()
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

