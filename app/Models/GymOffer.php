<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Offer ad: a bundle of gym services at a lower price, created by the owner.
 */
class GymOffer extends Model
{
    protected $fillable = [
        'gym_id', 'title', 'description', 'image', 'price', 'reach', 'starts_on', 'ends_on', 'is_active', 'views',
        'valid_until', 'booking_method', 'duration_days', 'max_attendance', 'show_negotiation', 'publishing_fee',
        'status', 'payment_method', 'transfer_reference', 'receipt', 'admin_note', 'batch', 'reviewed_at',
    ];

    public const PENDING = 'pending';
    public const PUBLISHED = 'published';
    public const REJECTED = 'rejected';

    /** payment_method values that mean a manual transfer the admin checks */
    public const TRANSFER_METHODS = ['vodafone_cash', 'insta_pay', 'manual_transfer'];

    protected $casts = [
        'price' => 'decimal:2',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_active' => 'boolean',
        'valid_until' => 'datetime',
        'show_negotiation' => 'boolean',
        'publishing_fee' => 'decimal:2',
        'reviewed_at' => 'datetime',
    ];

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function services()
    {
        return $this->belongsToMany(GymService::class, 'gym_offer_service');
    }

    /**
     * One offer per service of a gym: the newest wins (offers must be ordered newest first).
     */
    public static function newestPerService(Collection $offers): Collection
    {
        return $offers
            ->unique(fn (self $offer) => $offer->gym_id . ':' . $offer->services->pluck('id')->sort()->implode(','))
            ->values();
    }

    public function scopeRunning($query)
    {
        $today = now()->toDateString();

        return $query->where('is_active', true)
            ->where('status', self::PUBLISHED)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', now()))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))
            // a service trainees can't book (paused, its type hidden by admin, or deleted) takes its offers off the app
            ->whereHas('services')
            ->whereDoesntHave('services', fn ($q) => $q->where(fn ($w) => $w
                ->where('is_active', false)
                ->orWhereHas('service', fn ($c) => $c->where('is_visible', false))));
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function isTransfer(): bool
    {
        return in_array($this->payment_method, self::TRANSFER_METHODS, true);
    }

    public function isLive(): bool
    {
        return $this->is_active && $this->status !== self::PENDING && $this->status !== self::REJECTED
            && (! $this->valid_until || $this->valid_until->isFuture());
    }
}
