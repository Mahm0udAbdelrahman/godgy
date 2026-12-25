<?php

namespace App\Models;

use App\Enums\BookingStatusEnum;
use App\Enums\PriceTierEnum;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    protected $fillable = [
        'code', 'trainee_id', 'gym_id', 'branch_id', 'gym_service_id', 'gym_offer_id', 'negotiation_offer_id',
        'booking_date', 'tier', 'window_starts_at', 'window_ends_at', 'price', 'status', 'subscription_id', 'subscription_sale_id', 'resale_trial_id', 'checked_in_at', 'cash_confirmed_at', 'cancelled_at', 'disputed_at', 'dispute_reason',
        'dispute_settled_amount', 'dispute_resolved_at', 'dispute_resolved_by',
    ];

    protected $casts = [
        'booking_date' => 'date',
        'tier' => PriceTierEnum::class,
        'status' => BookingStatusEnum::class,
        'price' => 'decimal:2',
        'checked_in_at' => 'datetime',
        'cash_confirmed_at' => 'datetime',
        'disputed_at' => 'datetime',
        'dispute_settled_amount' => 'integer',
        'dispute_resolved_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function trainee()
    {
        return $this->belongsTo(User::class, 'trainee_id')->withTrashed();
    }

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function branch()
    {
        return $this->belongsTo(GymBranch::class, 'branch_id');
    }

    public function gymService()
    {
        return $this->belongsTo(GymService::class);
    }

    public function gymOffer()
    {
        return $this->belongsTo(GymOffer::class);
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    /** A resale's activation: the buyer pays here and takes the plan over (client change 2026-12). */
    public function sale()
    {
        return $this->belongsTo(SubscriptionSale::class, 'subscription_sale_id');
    }

    /** A market trial visit: free, started at reception with its code (client change 2026-12-21). */
    public function trial()
    {
        return $this->belongsTo(ResaleTrial::class, 'resale_trial_id');
    }

    public function isTrial(): bool
    {
        return $this->resale_trial_id !== null;
    }

    public function review()
    {
        return $this->hasOne(Rating::class)->where('target', 'gym');
    }

    public function payments()
    {
        return $this->morphMany(CashPayment::class, 'payable');
    }

    /**
     * Admin list filters: gym_id, q (trainee name / phone / email or booking code), from, to.
     * Status is left to the caller so per-status counts can share the same filters.
     */
    public function scopeFilter($query, array $filters)
    {
        return $query
            ->when($filters['gym_id'] ?? null, fn ($q, $v) => $q->where('gym_id', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('booking_date', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('booking_date', '<=', $v))
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('code', 'like', "%{$v}%")
                ->orWhereHas('trainee', fn ($t) => $t
                    ->where('name', 'like', "%{$v}%")
                    ->orWhere('phone', 'like', "%{$v}%")
                    ->orWhere('email', 'like', "%{$v}%"))));
    }

    /** "18:00 – 22:00" */
    public function windowLabel(): string
    {
        return substr((string) $this->window_starts_at, 0, 5) . ' – ' . substr((string) $this->window_ends_at, 0, 5);
    }

    /** The offer title when booked through an offer, otherwise the service name. */
    public function itemName(): string
    {
        return $this->gymOffer?->title ?? $this->gymService?->displayName() ?? '—';
    }

    public function scopeUpcoming($query)
    {
        return $query->whereIn('status', [BookingStatusEnum::BOOKED, BookingStatusEnum::CHECKED_IN, BookingStatusEnum::CASH_CONFIRMED]);
    }
}
