<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Offer ad: a bundle of gym services at a lower price, created by the owner.
 */
class GymOffer extends Model
{
    protected $fillable = [
        'gym_id', 'title', 'description', 'image', 'price', 'reach', 'starts_on', 'ends_on', 'is_active', 'views',
        'valid_until', 'booking_method', 'duration_days', 'max_attendance', 'show_negotiation', 'publishing_fee',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_active' => 'boolean',
        'valid_until' => 'datetime',
        'show_negotiation' => 'boolean',
        'publishing_fee' => 'decimal:2',
    ];

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function services()
    {
        return $this->belongsToMany(GymService::class, 'gym_offer_service');
    }

    public function scopeRunning($query)
    {
        $today = now()->toDateString();

        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', now()))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
    }

    public function isLive(): bool
    {
        return $this->is_active && (! $this->valid_until || $this->valid_until->isFuture());
    }
}
