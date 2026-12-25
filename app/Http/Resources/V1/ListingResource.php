<?php

namespace App\Http\Resources\V1;

use App\Enums\SellerPayoutStatusEnum;
use App\Enums\SubscriptionSaleStatusEnum;
use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.17 MarketListing. Expects gym.region, subscription and trials loaded.
 */
class ListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $price  = (int) round((float) $this->app_price);
        $fee    = (int) round($price * (float) $this->buyer_fee_rate / 100);
        $mine   = $viewer?->id === $this->seller_id;
        $buyer  = $viewer && $viewer->id === $this->buyer_id;
        // reserved: the agreed price and the snapshotted fees; listed: the asking price at today's rates
        $agreed    = $this->agreed_price !== null ? (int) round((float) $this->agreed_price) : $price;
        $sellerFee = $this->agreed_price !== null ? (int) round((float) $this->seller_fee) : (int) round($price * (float) $this->seller_fee_rate / 100);

        return [
            'id'              => $this->id,
            'subscription_id' => $this->subscription_id,
            'gym_id'          => $this->gym_id,
            'gym_name'        => $this->gym?->translated('name'),
            'area_name'       => $this->gym?->region?->translated('name') ?? '',
            'plan_kind'       => $this->subscription?->type->value,
            'window'          => $this->subscription?->tier->value,
            'from'            => F::time($this->subscription?->window_starts_at),
            'to'              => F::time($this->subscription?->window_ends_at),
            'days_left'       => $this->subscription?->remainingDays() ?? (int) $this->remaining_days,
            'seller_price'    => $price,
            'buyer_fee'       => $fee,
            'total'           => $price + $fee,
            'is_mine'         => $mine,
            'status'          => self::wireStatus($this->status),
            'trial_used'      => $viewer ? $this->trials->contains('buyer_id', $viewer->id) : false,
            // the seller's side: the fee the gym keeps and what they collect at the gym
            'seller_fee'      => $mine ? $sellerFee : null,
            'seller_gets'     => $mine ? $agreed - $sellerFee : null,
            // sold, money not handed over yet: «استلم X ج.م من الجيم»
            'seller_payout_pending' => $mine && in_array($this->payoutStatus(), SellerPayoutStatusEnum::open(), true) && $this->seller_paid_at === null,
            // the seller's money: to_pay → awaiting_seller (they confirm or report) → received / disputed
            'payout'          => $mine && $this->payoutStatus() ? [
                'status'      => $this->payoutStatus()->value,
                'amount'      => $agreed - $sellerFee,
                'received_amount' => $this->payout_received_amount,
                'paid_at'     => F::timestamp($this->seller_paid_at),
                'disputed_at' => $this->payoutStatus() === SellerPayoutStatusEnum::DISPUTED ? F::timestamp($this->payout_disputed_at) : null,
            ] : null,
            // the buyer's side, while reserved for them: go to the gym and pay
            'purchase'        => $buyer && in_array($this->status, [SubscriptionSaleStatusEnum::RESERVED, SubscriptionSaleStatusEnum::PAID], true)
                ? self::purchase($this->resource) : null,
        ];
    }

    /**
     * ResalePurchase — what the buyer shows and pays at the gym: the activation booking's code / QR,
     * the total, and where the gym is.
     */
    public static function purchase(\App\Models\SubscriptionSale $sale): ?array
    {
        $booking = $sale->booking;
        if (! $booking) {
            return null;
        }

        return [
            'booking_id'  => $booking->id,
            'code'        => $booking->code,
            'qr_payload'  => \App\Services\CodeGenerator::qrPayload('booking', $booking->id),
            'price'       => (int) round((float) $sale->agreed_price),
            'buyer_fee'   => (int) round((float) $sale->buyer_fee),
            'total'       => (int) round((float) $booking->price),
            'paid'        => $sale->status === SubscriptionSaleStatusEnum::PAID,
            'gym_name'    => (string) $sale->gym?->translated('name'),
            'gym_address' => (string) $sale->gym?->address,
            'lat'         => $sale->gym?->lat !== null ? (float) $sale->gym->lat : null,
            'lng'         => $sale->gym?->lng !== null ? (float) $sale->gym->lng : null,
        ];
    }

    public static function wireStatus(SubscriptionSaleStatusEnum $status): string
    {
        return match ($status) {
            SubscriptionSaleStatusEnum::LISTED    => 'active',
            SubscriptionSaleStatusEnum::COMPLETED => 'sold',
            SubscriptionSaleStatusEnum::CANCELLED => 'withdrawn',
            default                               => 'reserved',
        };
    }
}
