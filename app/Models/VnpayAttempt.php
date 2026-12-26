<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VnpayAttempt extends Model
{
    use Concerns\SerializesDatesLocally;

    protected $fillable = ['reference', 'amount', 'client_ip', 'expires_at', 'state'];
    protected $hidden = ['client_ip'];
    protected $casts = ['expires_at' => 'datetime', 'amount' => 'integer'];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function active(): bool
    {
        return $this->state === 'pending' && $this->expires_at->isFuture();
    }
}
