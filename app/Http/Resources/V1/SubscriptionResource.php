<?php

namespace App\Http\Resources\V1;

use App\Enums\FreezeStatusEnum;
use App\Enums\SubscriptionSaleStatusEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Services\GymRules;
use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.14 Subscription (+ FreezeRequest in `pending_freeze`).
 * Expects gym, plan, freezes and sales loaded.
 */
class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $rules   = app(GymRules::class);
        $now     = now();
        $freezes = $this->freezes->sortByDesc('id');
        $waiting = $freezes->first(fn ($f) => $f->status === FreezeStatusEnum::PENDING_PAYMENT);
        $running = $freezes->first(fn ($f) => $f->status === FreezeStatusEnum::ACTIVE && $f->starts_at <= $now && $f->ends_at > $now);
        $planned = $freezes->first(fn ($f) => $f->status === FreezeStatusEnum::ACTIVE && $f->starts_at > $now);
        $listing = $this->sales->first(fn ($s) => in_array($s->status, [SubscriptionSaleStatusEnum::LISTED, SubscriptionSaleStatusEnum::RESERVED, SubscriptionSaleStatusEnum::PAID], true));

        $expired = in_array($this->status, [SubscriptionStatusEnum::EXPIRED, SubscriptionStatusEnum::SOLD, SubscriptionStatusEnum::CANCELLED], true)
            || ($this->status === SubscriptionStatusEnum::ACTIVE && $this->ends_at && $this->ends_at->isPast());

        $status = match (true) {
            $this->status === SubscriptionStatusEnum::PENDING_PAYMENT => 'pending_activation',
            $expired                                                  => 'expired',
            $listing !== null                                         => 'listed_for_sale',
            $running !== null                                         => 'frozen',
            default                                                   => 'active',
        };

        $daysUsed = $this->starts_at && $this->starts_at->isPast()
            ? min($this->duration_days, (int) floor($this->starts_at->diffInDays($now)))
            : 0;

        $pending = $waiting ?? $planned;
        $gym     = $this->gym;
        $planOk  = $this->plan && $this->plan->isAvailable() && $gym?->isApproved() && $gym?->is_open;

        return [
            'id'             => $this->id,
            'gym_id'         => $this->gym_id,
            'gym_name'       => $gym?->translated('name'),
            'service_id'     => $this->subscription_plan_id,
            'plan_kind'      => $this->type->value,
            'window'         => $this->tier->value,
            'from'           => F::time($this->window_starts_at),
            'to'             => F::time($this->window_ends_at),
            'price'          => F::money($this->price),
            'duration_days'  => $this->duration_days,
            'days_used'      => $daysUsed,
            'starts_at'      => F::timestamp($this->starts_at),
            'ends_at'        => F::timestamp($this->ends_at),
            'status'         => $status,
            'freeze_used'    => (bool) $this->freeze_used,
            'can_freeze'     => $gym ? $rules->featureEnabled($gym, 'freeze') : false,
            'can_sell'       => $gym ? $rules->featureEnabled($gym, 'sale') : false,
            'can_renew'      => (bool) $planOk && $status !== 'listed_for_sale' && $status !== 'pending_activation',
            'pending_freeze' => $pending ? [
                'days'      => (int) $pending->days,
                'starts_at' => F::timestamp($pending->starts_at),
                'fee'       => F::money($pending->fee),
                'status'    => $pending->status === FreezeStatusEnum::PENDING_PAYMENT ? 'pending' : 'confirmed',
            ] : null,
        ];
    }
}
