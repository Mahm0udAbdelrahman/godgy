<?php

namespace App\Models;

use App\Enums\CashPaymentStatusEnum;
use Illuminate\Database\Eloquent\Model;

class CashPayment extends Model
{
    protected $fillable = [
        'gym_id', 'trainee_id', 'payable_type', 'payable_id', 'amount', 'amount_received', 'commission_rate', 'commission_amount',
        'status', 'received_by', 'trainee_responded_at', 'reference', 'add_on_ids', 'summary',
    ];

    protected $casts = [
        'status' => CashPaymentStatusEnum::class,
        'amount' => 'decimal:2',
        'commission_rate' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'trainee_responded_at' => 'datetime',
        'add_on_ids' => 'array',
    ];

    public function payable()
    {
        return $this->morphTo();
    }

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function trainee()
    {
        return $this->belongsTo(User::class, 'trainee_id')->withTrashed();
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
