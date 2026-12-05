<?php

namespace App\Models;

use App\Enums\NegotiationStatusEnum;
use App\Enums\PriceTierEnum;
use Illuminate\Database\Eloquent\Model;

class NegotiationOffer extends Model
{
    protected $fillable = ['trainee_id', 'gym_id', 'negotiable_type', 'negotiable_id', 'tier', 'date', 'amount', 'status', 'used_at'];

    protected $casts = [
        'status' => NegotiationStatusEnum::class,
        'tier' => PriceTierEnum::class,
        'amount' => 'decimal:2',
        'used_at' => 'datetime',
        'date' => 'date',
    ];

    public function negotiable()
    {
        return $this->morphTo();
    }

    public function trainee()
    {
        return $this->belongsTo(User::class, 'trainee_id');
    }

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function isUsable(): bool
    {
        return $this->status === NegotiationStatusEnum::ACCEPTED && $this->used_at === null;
    }
}
