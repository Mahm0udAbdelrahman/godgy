<?php

namespace App\Models;

use App\Enums\PriceTierEnum;
use Illuminate\Database\Eloquent\Model;

class PriceTier extends Model
{
    protected $fillable = ['priceable_type', 'priceable_id', 'tier', 'starts_at', 'ends_at', 'price'];

    protected $casts = [
        'tier' => PriceTierEnum::class,
        'price' => 'decimal:2',
    ];

    public function priceable()
    {
        return $this->morphTo();
    }

    /**
     * Whether a time (H:i:s) falls inside this window; windows may cross midnight.
     */
    public function containsTime(string $time): bool
    {
        if ($this->starts_at <= $this->ends_at) {
            return $time >= $this->starts_at && $time <= $this->ends_at;
        }

        return $time >= $this->starts_at || $time <= $this->ends_at;
    }
}
