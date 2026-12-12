<?php

namespace App\Models;

use App\Enums\PlatformTransactionTypeEnum;
use Illuminate\Database\Eloquent\Model;

class PlatformTransaction extends Model
{
    protected $fillable = ['type', 'amount', 'user_id', 'gym_id', 'reference_type', 'reference_id', 'description'];

    protected $casts = [
        'type' => PlatformTransactionTypeEnum::class,
        'amount' => 'decimal:2',
    ];

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function gym()
    {
        return $this->belongsTo(Gym::class)->withTrashed();
    }

    public function reference()
    {
        return $this->morphTo();
    }
}
