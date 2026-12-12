<?php

namespace App\Models;

use App\Enums\MarketingAdStatusEnum;
use App\Enums\MarketingPaymentMethodEnum;
use Illuminate\Database\Eloquent\Model;

class MarketingAd extends Model
{
    protected $fillable = [
        'user_id', 'seller_name', 'day_price', 'title', 'description', 'image', 'images', 'price', 'category', 'contact_phone', 'duration_days', 'fee', 'payment_method',
        'transfer_reference', 'receipt', 'status', 'admin_note', 'published_at', 'expires_at', 'views',
    ];

    protected $casts = [
        'status' => MarketingAdStatusEnum::class,
        'payment_method' => MarketingPaymentMethodEnum::class,
        'fee' => 'decimal:2',
        'day_price' => 'decimal:2',
        'images' => 'array',
        'category' => \App\Enums\MarketingCategoryEnum::class,
        'published_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function scopePublished($query)
    {
        return $query->where('status', MarketingAdStatusEnum::PUBLISHED)->where('expires_at', '>', now());
    }
}
