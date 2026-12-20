<?php

namespace App\Http\Resources\V1;

use App\Enums\FreezeStatusEnum;
use App\Enums\SubscriptionSaleStatusEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Models\GymRequest;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Services\Api\SubscriptionService;
use App\Services\GymRules;
use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.14 Subscription (+ FreezeRequest in `pending_freeze`).
 * Expects gym, plan, freezes and sales loaded (check_ins_count / checked_in_today are read when loaded).
 */
class SubscriptionResource extends JsonResource
{
    /**
     * The status the app shows: pending_activation, expired, listed_for_sale, awaiting_unfreeze,
     * frozen or active.
     */
    public static function statusOf(Subscription $s): string
    {
        $now     = now();
        $running = $s->freezes->first(fn ($f) => $f->status === FreezeStatusEnum::ACTIVE && $f->starts_at <= $now && $f->ends_at > $now);
        // the frozen days ran out and the gym hasn't confirmed the unfreeze (between cron runs too)
        $waiting = $s->freezes->first(fn ($f) => $f->status === FreezeStatusEnum::AWAITING_UNFREEZE
            || ($f->status === FreezeStatusEnum::ACTIVE && $f->fee_status === SubscriptionFreeze::FEE_OWED && $f->ends_at <= $now));
        $listing = $s->sales->first(fn ($x) => in_array($x->status, [SubscriptionSaleStatusEnum::LISTED, SubscriptionSaleStatusEnum::RESERVED, SubscriptionSaleStatusEnum::PAID], true));

        $expired = in_array($s->status, [SubscriptionStatusEnum::EXPIRED, SubscriptionStatusEnum::SOLD, SubscriptionStatusEnum::CANCELLED], true)
            || ($s->status === SubscriptionStatusEnum::ACTIVE && $s->ends_at && $s->ends_at->isPast());

        return match (true) {
            $s->status === SubscriptionStatusEnum::PENDING_PAYMENT => 'pending_activation',
            $expired                                               => 'expired',
            $listing !== null                                      => 'listed_for_sale',
            $waiting !== null                                      => 'awaiting_unfreeze',
            $running !== null                                      => 'frozen',
            default                                                => 'active',
        };
    }

    public function toArray(Request $request): array
    {
        $rules   = app(GymRules::class);
        $now     = now();
        $freezes = $this->freezes->sortByDesc('id');
        $waiting = $freezes->first(fn ($f) => $f->status === FreezeStatusEnum::PENDING_PAYMENT);
        $planned = $freezes->first(fn ($f) => $f->status === FreezeStatusEnum::ACTIVE && $f->starts_at > $now);
        // the freeze holding the plan, or planned, with its fee — owed until the gym confirms the unfreeze
        $current = $freezes->first(fn ($f) => in_array($f->status, [FreezeStatusEnum::ACTIVE, FreezeStatusEnum::AWAITING_UNFREEZE], true)
            && ($f->fee_status === SubscriptionFreeze::FEE_OWED || $f->ends_at > $now));
        $status  = self::statusOf($this->resource);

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
            // the daily "check in today": days checked in on this plan (a renewal counts its own)
            'check_in_days'    => SubscriptionService::checkInDays($this->resource),
            'checked_in_today' => SubscriptionService::checkedInToday($this->resource),
            'can_freeze'     => $gym ? $rules->featureEnabled($gym, 'freeze') : false,
            'can_sell'       => $gym ? $rules->featureEnabled($gym, 'sale') : false,
            // only in the plan's last renewal_window_days (0 ≤ days left ≤ N) and while it runs
            'can_renew'      => (bool) $planOk && app(SubscriptionService::class)->inRenewalWindow($this->resource),
            'renew_opens_on' => F::date(app(SubscriptionService::class)->renewalOpensOn($this->resource)),
            'freeze'         => $current ? [
                'days'               => (int) $current->days,
                'starts_at'          => F::timestamp($current->starts_at),
                'ends_at'            => F::timestamp($current->ends_at),
                'fee'                => F::money($current->fee),
                'fee_status'         => $current->fee_status,
                'unfreeze_requested' => GymRequest::where('requestable_type', $current->getMorphClass())
                    ->where('requestable_id', $current->id)->pending()->exists(),
            ] : null,
            'pending_freeze' => $pending ? [
                'days'      => (int) $pending->days,
                'starts_at' => F::timestamp($pending->starts_at),
                'fee'       => F::money($pending->fee),
                'status'    => $pending->status === FreezeStatusEnum::PENDING_PAYMENT ? 'pending' : 'confirmed',
            ] : null,
        ];
    }
}
