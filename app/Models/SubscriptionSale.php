<?php

namespace App\Models;

use App\Enums\SellerPayoutStatusEnum;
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
        'payout_disputed_at', 'payout_dispute_reason', 'payout_received_amount', 'payout_resolved_at', 'payout_resolved_by',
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
        'payout_disputed_at' => 'datetime',
        'payout_resolved_at' => 'datetime',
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

    /**
     * Where the seller's money stands once the plan moved; null before that, and for a sale on the
     * old handover steps (paid in the walk).
     */
    public function payoutStatus(): ?SellerPayoutStatusEnum
    {
        return match (true) {
            ! $this->isBookingStyle() || $this->status !== SubscriptionSaleStatusEnum::COMPLETED => null,
            $this->seller_confirmed_at !== null => SellerPayoutStatusEnum::RECEIVED,
            // also before the gym marked it paid: the seller says it won't pay
            $this->payout_disputed_at !== null && $this->payout_resolved_at === null => SellerPayoutStatusEnum::DISPUTED,
            $this->seller_paid_at === null      => SellerPayoutStatusEnum::TO_PAY,
            default                             => SellerPayoutStatusEnum::AWAITING_SELLER,
        };
    }

    /** Sold like a booking, and the seller hasn't confirmed their money yet. */
    public function scopePayoutOpen($query)
    {
        return $query->where('status', SubscriptionSaleStatusEnum::COMPLETED)->whereNotNull('booking_id')->whereNull('seller_confirmed_at');
    }

    public function scopePayoutDisputed($query)
    {
        return $query->payoutOpen()->whereNotNull('payout_disputed_at')->whereNull('payout_resolved_at');
    }

    /** What the gym still owes the seller: their money less the part they said they got. */
    public function sellerOwed(): float
    {
        return max(0, round($this->sellerNet() - (float) $this->payout_received_amount, 2));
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
