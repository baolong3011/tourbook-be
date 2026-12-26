<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

use App\Models\Concerns\SerializesDatesLocally;
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SerializesDatesLocally;

    protected $fillable = [
        'email',
        'password',
        'name',
        'phone',
        'avatar',
        'role',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    protected static function booted(): void
    {
        static::updated(function (User $user) {
            if ($user->wasChanged(['role', 'status', 'password', 'email'])) {
                $user->tokens()->delete();
            }
        });
        static::deleted(fn (User $user) => $user->tokens()->delete());
    }

    // Relationships
    public function tours()
    {
        return $this->hasMany(Tour::class, 'created_by');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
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

    public function scopeAdmins($query)
    {
        return $query->where('role', 'admin');
    }

    public function scopeUsers($query)
    {
        return $query->where('role', 'user');
    }

    // Accessors & Mutators
    public function getIsAdminAttribute()
    {
        return $this->role === 'admin';
    }

    public function getIsUserAttribute()
    {
        return $this->role === 'user';
    }
}

