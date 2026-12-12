<?php

namespace App\Http\Resources\V1;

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
            'is_mine'         => $viewer?->id === $this->seller_id,
            'status'          => self::wireStatus($this->status),
            'trial_used'      => $viewer ? $this->trials->contains('buyer_id', $viewer->id) : false,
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
