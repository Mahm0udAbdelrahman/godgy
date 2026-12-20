<?php

namespace App\Services\Api;

use App\Enums\FreezeStatusEnum;
use App\Enums\GymRequestStatusEnum;
use App\Enums\GymRequestTypeEnum;
use App\Enums\SubscriptionSaleStatusEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Exceptions\BusinessException;
use App\Models\GymRequest;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\User;
use App\Services\GymRequestService;
use App\Services\GymRules;
use App\Services\Notifier;
use App\Services\SettingService;
use App\Services\WalletService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Plan freeze (contract §4.9, §9.2; client change request 2026-12, step 4):
 *  - fee = ceil(price ÷ duration_days × freeze_fee_rate × days), 1–30 days, once per plan
 *  - a freeze starts at once, with no gym request: the end date moves by the days and the fee is owed
 *  - unfreezing always goes through the gym (an `unfreeze` request carrying the fee): the trainee
 *    pays in cash, the gym confirms, GODGY's share (freeze_platform_share) is debited from the
 *    gym's package, and frozen days not used come back off the end date
 *  - when the days run out unconfirmed the freeze waits (`awaiting_unfreeze`: no entry, no check-in)
 *  - a freeze that hasn't started is cancelled for free, at once
 */
class FreezeService
{
    public const MIN_DAYS = 1;
    public const MAX_DAYS = 30;

    public function __construct(
        private GymRules $rules,
        private SettingService $settings,
        private SubscriptionService $subscriptions,
        private GymRequestService $requests,
        private WalletService $wallet,
    ) {}

    public function fee(Subscription $subscription, int $days): int
    {
        $rate = (float) $this->settings->get('freeze_fee_rate') / 100;

        return (int) ceil(round((float) $subscription->price / $subscription->duration_days * $rate * $days, 6));
    }

    public function quote(User $trainee, Subscription $subscription, int $days): array
    {
        $this->subscriptions->assertOwner($trainee, $subscription);
        $this->assertDays($days);

        return [
            'days'          => $days,
            'fee'           => $this->fee($subscription, $days),
            'ends_at_after' => $subscription->ends_at?->copy()->addDays($days),
        ];
    }

    /**
     * POST /subscriptions/{id}/freeze — starts at once, no gym request: the plan is frozen from
     * `starts_at`, its end date moves by the days now, and the fee is owed until the trainee pays
     * it at the gym to unfreeze (an `unfreeze` request the gym confirms).
     */
    public function request(User $trainee, Subscription $subscription, array $data): SubscriptionFreeze
    {
        $this->subscriptions->assertOwner($trainee, $subscription);
        $this->assertDays((int) $data['days']);
        $this->rules->assertFeature($subscription->gym, 'freeze');

        $freeze = DB::transaction(function () use ($subscription, $data) {
            $subscription = Subscription::whereKey($subscription->id)->lockForUpdate()->first();

            if ($subscription->freeze_used) {
                throw new BusinessException(__('You already used the one freeze of this plan.'));
            }
            if ($subscription->status !== SubscriptionStatusEnum::ACTIVE || ! $subscription->ends_at || $subscription->ends_at->isPast()) {
                throw new BusinessException(__('Only an active plan can be frozen.'));
            }
            if ($subscription->sales()->whereIn('status', [SubscriptionSaleStatusEnum::LISTED, SubscriptionSaleStatusEnum::RESERVED, SubscriptionSaleStatusEnum::PAID])->exists()) {
                throw new BusinessException(__('A plan on the market cannot be frozen.'));
            }

            $days  = (int) $data['days'];
            $start = Carbon::parse($data['starts_at'])->utc();
            if ($start->lt(now()->subMinutes(10)) || $start->gte($subscription->ends_at)) {
                throw BusinessException::field('starts_at', __('The freeze must start between now and the end of your plan.'));
            }
            $start = $start->isPast() ? now() : $start;

            $freeze = $subscription->freezes()->create([
                'days'       => $days,
                'fee'        => $this->fee($subscription, $days),
                'fee_status' => SubscriptionFreeze::FEE_OWED,
                'starts_at'  => $start,
                'ends_at'    => $start->copy()->addDays($days),
                'status'     => FreezeStatusEnum::ACTIVE,
            ]);
            $subscription->update(['freeze_used' => true, 'ends_at' => $subscription->ends_at->copy()->addDays($days)]);

            return $freeze;
        });

        $subscription->refresh();
        // a freeze planned for later is announced by the morning reminder on its day
        if ($freeze->starts_at <= now()) {
            Notifier::users($trainee, 'freeze_started', [
                'plan'  => Notifier::label('enums.' . $subscription->type->value),
                'gym'   => Notifier::name($subscription->gym),
                'until' => Notifier::date($freeze->ends_at),
            ], ['subject' => $freeze, 'collapse' => 'subscription-' . $subscription->id, 'data' => ['subscription_id' => $subscription->id]]);
        }

        return $freeze;
    }

    /**
     * The freeze holding the plan (running, or its days over and waiting for the gym), or a
     * planned one that hasn't started.
     */
    public function openFreeze(Subscription $subscription): ?SubscriptionFreeze
    {
        return $subscription->freezes()
            ->whereIn('status', [FreezeStatusEnum::ACTIVE, FreezeStatusEnum::AWAITING_UNFREEZE, FreezeStatusEnum::PENDING_PAYMENT])
            ->latest('id')->first();
    }

    /**
     * The gym confirmed it collected the freeze fee in cash (the `unfreeze` request): the plan
     * runs again, frozen days not used yet come back off the end date, the fee is paid and
     * GODGY's share (freeze_platform_share) is debited from the gym's package.
     *
     * @return array{fee: int, admin_share: int}
     */
    public function confirmUnfreeze(SubscriptionFreeze $freeze, User $by): array
    {
        $result = DB::transaction(function () use ($freeze, $by) {
            $freeze       = SubscriptionFreeze::whereKey($freeze->id)->lockForUpdate()->first();
            $subscription = Subscription::with(['gym', 'trainee'])->whereKey($freeze?->subscription_id)->lockForUpdate()->first();

            if (! $freeze || ! in_array($freeze->status, [FreezeStatusEnum::ACTIVE, FreezeStatusEnum::AWAITING_UNFREEZE], true)
                || $freeze->fee_status !== SubscriptionFreeze::FEE_OWED) {
                throw new BusinessException(__('This request was already handled.'));
            }

            $fee   = (int) round((float) $freeze->fee);
            $share = $this->adminShare($fee);
            $this->wallet->deductCommission($subscription->gym, $share, $freeze,
                __('Freeze share — :name', ['name' => $subscription->trainee?->name]), WalletTransactionTypeEnum::FREEZE, true);

            if ($freeze->status === FreezeStatusEnum::ACTIVE && $freeze->ends_at->isFuture()) {
                // ended early: the frozen days not used come back off the end date
                $usedDays   = $freeze->starts_at->isFuture() ? 0 : (int) ceil($freeze->starts_at->diffInHours(now()) / 24);
                $unusedDays = max(0, $freeze->days - $usedDays);
                $freeze->update(['status' => FreezeStatusEnum::ENDED_EARLY, 'ended_early_at' => now(), 'ends_at' => now(), 'fee_status' => SubscriptionFreeze::FEE_PAID]);
                $subscription->update(['ends_at' => $subscription->ends_at->copy()->subDays($unusedDays)]);
            } else {
                $freeze->update(['status' => FreezeStatusEnum::COMPLETED, 'fee_status' => SubscriptionFreeze::FEE_PAID]);
            }

            $this->requests->close($freeze, GymRequestStatusEnum::CONFIRMED, $by);

            return ['fee' => $fee, 'admin_share' => $share, 'subscription' => $subscription->fresh(['gym', 'trainee'])];
        });

        $subscription = $result['subscription'];
        Notifier::users($subscription->trainee, 'unfreeze_confirmed', [
            'gym'   => Notifier::name($subscription->gym),
            'until' => Notifier::date($subscription->ends_at),
        ], ['subject' => $freeze, 'collapse' => 'subscription-' . $subscription->id, 'data' => ['subscription_id' => $subscription->id]]);
        Notifier::gym($subscription->gym, 'freeze_fee_recorded', ['fee' => $result['fee'], 'share' => $result['admin_share']],
            ['subject' => $freeze, 'data' => ['amount' => $result['admin_share']]]);

        return ['fee' => $result['fee'], 'admin_share' => $result['admin_share']];
    }

    public function adminShareRate(): float
    {
        return (float) $this->settings->get('freeze_platform_share') / 100;
    }

    public function adminShare(int $fee): int
    {
        return (int) round($fee * $this->adminShareRate());
    }

    /**
     * POST /subscriptions/{id}/unfreeze — a freeze that hasn't started is cancelled at once and for
     * free (the days come off the end date, the one freeze is free again). A running freeze, or one
     * whose days are over, needs the gym: this opens an `unfreeze` request carrying the fee, which
     * the trainee pays in cash at the gym; the gym's confirmation unfreezes the plan.
     *
     * @return string the message to show
     */
    public function unfreeze(User $trainee, Subscription $subscription): string
    {
        $this->subscriptions->assertOwner($trainee, $subscription);

        $outcome = DB::transaction(function () use ($trainee, $subscription) {
            $subscription = Subscription::with('gym')->whereKey($subscription->id)->lockForUpdate()->first();
            $freeze = $subscription->freezes()
                ->whereIn('status', [FreezeStatusEnum::ACTIVE, FreezeStatusEnum::AWAITING_UNFREEZE, FreezeStatusEnum::PENDING_PAYMENT])
                ->latest('id')->lockForUpdate()->first();

            if (! $freeze || ($freeze->status === FreezeStatusEnum::ACTIVE && $freeze->fee_status === SubscriptionFreeze::FEE_PAID && $freeze->ends_at->isPast())) {
                throw new BusinessException(__("This plan isn't frozen."));
            }

            // Not started yet (or a request left from the old flow): cancel it, free and at once
            if ($freeze->status === FreezeStatusEnum::PENDING_PAYMENT || $freeze->starts_at->isFuture()) {
                $wasActive = $freeze->status === FreezeStatusEnum::ACTIVE;
                $freeze->update(['status' => FreezeStatusEnum::CANCELLED]);
                if ($wasActive) {
                    $subscription->update(['freeze_used' => false, 'ends_at' => $subscription->ends_at->copy()->subDays($freeze->days)]);
                }
                GymRequest::where('requestable_type', $freeze->getMorphClass())->where('requestable_id', $freeze->id)->pending()->delete();

                return ['cancelled', $freeze, null];
            }

            // Paid before (the old flow): ending it early needs no gym
            if ($freeze->fee_status === SubscriptionFreeze::FEE_PAID) {
                $usedDays   = (int) ceil($freeze->starts_at->diffInHours(now()) / 24);
                $unusedDays = max(0, $freeze->days - $usedDays);
                $freeze->update(['status' => FreezeStatusEnum::ENDED_EARLY, 'ended_early_at' => now(), 'ends_at' => now()]);
                $subscription->update(['ends_at' => $subscription->ends_at->copy()->subDays($unusedDays)]);

                return ['ended', $freeze, null];
            }

            $open = GymRequest::where('requestable_type', $freeze->getMorphClass())->where('requestable_id', $freeze->id)->pending()->first();
            if ($open) {
                throw (new BusinessException(__('Your unfreeze is already waiting for the gym — pay EGP :fee at reception.', ['fee' => (int) round((float) $freeze->fee)])))
                    ->withReason('unfreeze_already_requested');
            }

            $request = $this->requests->open(GymRequestTypeEnum::UNFREEZE, $subscription->gym, $trainee, $freeze, (float) $freeze->fee,
                __('Unfreeze · :plan · :days-day freeze', ['plan' => $subscription->type->label(), 'days' => $freeze->days]));

            return ['requested', $freeze, $request];
        });

        [$what, $freeze, $request] = $outcome;
        $fee = (int) round((float) $freeze->fee);

        return match ($what) {
            'cancelled' => __('Freeze cancelled — your plan runs as before.'),
            'ended'     => __('Unfrozen — your plan is running again.'),
            default     => tap(__('Go to the gym and pay EGP :fee to unfreeze your plan.', ['fee' => $fee]), function () use ($subscription, $trainee, $freeze, $request, $fee) {
                Notifier::gym($subscription->gym, 'unfreeze_requested', [
                    'trainee' => $trainee->name,
                    'plan'    => Notifier::label('enums.' . $subscription->type->value),
                    'fee'     => $fee,
                ], ['subject' => $freeze, 'id' => $request->id, 'collapse' => 'subscription-' . $subscription->id,
                    'data' => ['request_id' => $request->id, 'subscription_id' => $subscription->id, 'amount' => $fee]]);
            }),
        };
    }

    private function assertDays(int $days): void
    {
        if ($days < self::MIN_DAYS || $days > self::MAX_DAYS) {
            throw BusinessException::field('days', __('Pick between :min and :max days.', ['min' => self::MIN_DAYS, 'max' => self::MAX_DAYS]));
        }
    }
}
