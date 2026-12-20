<?php

namespace App\Models;

use App\Enums\SubscriptionSaleStatusEnum;
use Illuminate\Database\Eloquent\Model;

class SubscriptionSale extends Model
{
    protected $fillable = [
        'subscription_id', 'seller_id', 'buyer_id', 'gym_id', 'negotiation_offer_id', 'booking_id', 'remaining_days',
        'app_price', 'min_accepted_price', 'agreed_price', 'seller_fee_rate', 'buyer_fee_rate', 'platform_fee_rate',
        'seller_fee', 'buyer_fee', 'platform_fee',
        'visit_code', 'visit_used_at', 'gym_confirmed_at', 'buyer_confirmed_at', 'seller_confirmed_at', 'status',
        'seller_paid_at', 'transferred_at',
    ];

    protected $casts = [
        'status' => SubscriptionSaleStatusEnum::class,
        'app_price' => 'decimal:2',
        'min_accepted_price' => 'decimal:2',
        'agreed_price' => 'decimal:2',
        'seller_fee_rate' => 'decimal:2',
        'buyer_fee_rate' => 'decimal:2',
        'platform_fee_rate' => 'decimal:2',
        'platform_fee' => 'decimal:2',
        'seller_fee' => 'decimal:2',
        'buyer_fee' => 'decimal:2',
        'visit_used_at' => 'datetime',
        'gym_confirmed_at' => 'datetime',
        'buyer_confirmed_at' => 'datetime',
        'seller_confirmed_at' => 'datetime',
        'seller_paid_at' => 'datetime',
        'transferred_at' => 'datetime',
    ];

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_id')->withTrashed();
    }

    public function buyer()
    {
        return $this->belongsTo(User::class, 'buyer_id')->withTrashed();
    }

    public function trials()
    {
        return $this->hasMany(ResaleTrial::class);
    }

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    /** The buyer's activation booking (code / QR at reception) — null for a sale on the old handover steps. */
    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    /** Activated at the gym like a booking (reserved after 2026-12-20), not walked through the 4 steps. */
    public function isBookingStyle(): bool
    {
        return $this->booking_id !== null;
    }

    /** Amount the buyer pays in cash: agreed price + buyer fee. */
    public function buyerTotal(): float
    {
        return round((float) $this->agreed_price + (float) $this->buyer_fee, 2);
    }

    /** Amount the gym owner hands to the seller: agreed price - seller fee. */
    public function sellerNet(): float
    {
        return round((float) $this->agreed_price - (float) $this->seller_fee, 2);
    }
}
