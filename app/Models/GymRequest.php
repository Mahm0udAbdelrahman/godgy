<?php

namespace App\Models;

use App\Enums\GymRequestStatusEnum;
use App\Enums\GymRequestTypeEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * Something waiting for the gym owner / staff: booking cash, subscription payment,
 * freeze fee or subscription resale payment.
 */
class GymRequest extends Model
{
    protected $fillable = [
        'gym_id', 'branch_id', 'trainee_id', 'type', 'requestable_type', 'requestable_id', 'amount', 'details',
        'status', 'reject_reason', 'handled_by', 'handled_at',
    ];

    protected $casts = [
        'type' => GymRequestTypeEnum::class,
        'status' => GymRequestStatusEnum::class,
        'amount' => 'decimal:2',
        'handled_at' => 'datetime',
    ];

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function trainee()
    {
        return $this->belongsTo(User::class, 'trainee_id')->withTrashed();
    }

    public function requestable()
    {
        return $this->morphTo();
    }

    public function scopePending($query)
    {
        return $query->where('status', GymRequestStatusEnum::PENDING);
    }
}
