<?php

namespace App\Models;

use App\Enums\FreezeStatusEnum;
use Illuminate\Database\Eloquent\Model;

class SubscriptionFreeze extends Model
{
    public const FEE_OWED = 'owed';
    public const FEE_PAID = 'paid';

    protected $fillable = ['subscription_id', 'days', 'fee', 'fee_status', 'starts_at', 'ends_at', 'ended_early_at', 'status'];

    protected $casts = [
        'status' => FreezeStatusEnum::class,
        'fee' => 'decimal:2',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'ended_early_at' => 'datetime',
    ];

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * Running (started, days not over) or waiting for the gym to confirm the unfreeze.
     */
    public function holdsPlan(): bool
    {
        return $this->status === FreezeStatusEnum::AWAITING_UNFREEZE
            || ($this->status === FreezeStatusEnum::ACTIVE && $this->starts_at <= now());
    }

    public function payments()
    {
        return $this->morphMany(CashPayment::class, 'payable');
    }
}
