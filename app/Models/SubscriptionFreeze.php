<?php

namespace App\Models;

use App\Enums\FreezeStatusEnum;
use Illuminate\Database\Eloquent\Model;

class SubscriptionFreeze extends Model
{
    protected $fillable = ['subscription_id', 'days', 'fee', 'starts_at', 'ends_at', 'ended_early_at', 'status'];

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

    public function payments()
    {
        return $this->morphMany(CashPayment::class, 'payable');
    }
}
