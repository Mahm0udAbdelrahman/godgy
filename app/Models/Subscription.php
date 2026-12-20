<?php

namespace App\Models;

use App\Enums\FreezeStatusEnum;
use App\Enums\PriceTierEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Enums\SubscriptionTypeEnum;
use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    protected $fillable = [
        'trainee_id', 'gym_id', 'subscription_plan_id', 'negotiation_offer_id', 'parent_id', 'type', 'duration_days',
        'tier', 'window_starts_at', 'window_ends_at', 'price', 'status', 'requested_start_at', 'starts_at', 'ends_at', 'freeze_used',
    ];

    protected $casts = [
        'type' => SubscriptionTypeEnum::class,
        'tier' => PriceTierEnum::class,
        'status' => SubscriptionStatusEnum::class,
        'price' => 'decimal:2',
        'requested_start_at' => 'datetime',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'freeze_used' => 'boolean',
    ];

    public function trainee()
    {
        return $this->belongsTo(User::class, 'trainee_id')->withTrashed();
    }

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function freezes()
    {
        return $this->hasMany(SubscriptionFreeze::class);
    }

    public function sales()
    {
        return $this->hasMany(SubscriptionSale::class);
    }

    public function checkIns()
    {
        return $this->hasMany(SubscriptionCheckIn::class);
    }

    public function payments()
    {
        return $this->morphMany(CashPayment::class, 'payable');
    }

    public function scopeRunning($query)
    {
        return $query->where('status', SubscriptionStatusEnum::ACTIVE)->where('ends_at', '>', now());
    }

    /**
     * The freeze currently in effect, if any.
     */
    public function currentFreeze(): ?SubscriptionFreeze
    {
        return $this->freezes()
            ->where('status', FreezeStatusEnum::ACTIVE)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->first();
    }

    public function remainingDays(): int
    {
        if (! $this->ends_at || $this->ends_at->isPast()) {
            return 0;
        }

        $from = $this->starts_at && $this->starts_at->isFuture() ? $this->starts_at : now();

        return (int) ceil($from->diffInHours($this->ends_at) / 24);
    }
}
