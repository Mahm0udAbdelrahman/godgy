<?php

namespace App\Http\Resources\V1;

use App\Enums\WalletTransactionTypeEnum;
use App\Models\CashPayment;
use App\Models\GymOffer;
use App\Models\MarketingAd;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\SubscriptionSale;
use App\Models\TopupRequest;
use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §7.11 LedgerEntry — signed amount; the description is built in the request's language.
 */
class LedgerEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $ref = $this->reference;

        $subject = match (true) {
            $ref instanceof CashPayment        => $ref->trainee?->name,
            $ref instanceof SubscriptionFreeze => $ref->subscription?->trainee?->name,
            $ref instanceof SubscriptionSale   => $ref->buyer?->name,
            $ref instanceof Subscription       => $ref->trainee?->name,
            $ref instanceof TopupRequest       => $ref->package?->translated('name'),
            $ref instanceof GymOffer           => $ref->title,
            $ref instanceof MarketingAd        => $ref->title,
            default                            => null,
        };

        return [
            'id'          => $this->id,
            'type'        => $this->type->value,
            'description' => $this->type->label() . ($subject ? ' — ' . $subject : ''),
            'note'        => $this->type === WalletTransactionTypeEnum::TOPUP && $ref instanceof TopupRequest ? $ref->method->label() : '',
            'amount'      => F::money($this->amount),
            'created_at'  => F::timestamp($this->created_at),
        ];
    }
}
