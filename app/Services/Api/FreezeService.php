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
 * Plan freeze (contract §4.9, §9.2):
 *  - fee = ceil(price ÷ duration_days × freeze_fee_rate × days), 1–30 days, once per plan
 *  - waits for the gym (pending request); the gym collects the fee in cash and GODGY's share
 *    (freeze_platform_share) is debited from the owner's package; the end date moves by the days
 *  - "Unfreeze": ends a running freeze early (stays used, nothing refunded, unused days are
 *    taken back from the end date) or withdraws a freeze the gym hasn't confirmed yet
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

    public function request(User $trainee, Subscription $subscription, array $data): SubscriptionFreeze
    {
        $this->subscriptions->assertOwner($trainee, $subscription);
        $this->assertDays((int) $data['days']);
        $this->rules->assertFeature($subscription->gym, 'freeze');

        return DB::transaction(function () use ($trainee, $subscription, $data) {
            $subscription = Subscription::whereKey($subscription->id)->lockForUpdate()->first();

            if ($subscription->freeze_used) {
                throw new BusinessException(__('You already used the one freeze of this plan.'));
            }
            if ($subscription->freezes()->where('status', FreezeStatusEnum::PENDING_PAYMENT)->exists()) {
                throw new BusinessException(__('A freeze is already waiting for the gym.'));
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

            $freeze = $subscription->freezes()->create([
                'days'      => $days,
                'fee'       => $this->fee($subscription, $days),
                'starts_at' => $start,
                'ends_at'   => $start->copy()->addDays($days),
                'status'    => FreezeStatusEnum::PENDING_PAYMENT,
            ]);

            $request = $this->requests->open(GymRequestTypeEnum::FREEZE, $subscription->gym, $trainee, $freeze, (float) $freeze->fee,
                __(':days-day freeze · :plan', ['days' => $days, 'plan' => $subscription->type->label()]));

            Notifier::gym($subscription->gym, 'freeze_requested', [
                'trainee' => $trainee->name,
                'plan'    => Notifier::label('enums.' . $subscription->type->value),
                'days'    => $days,
                'from'    => Notifier::date($freeze->starts_at),
                'fee'     => (int) round((float) $freeze->fee),
            ], ['subject' => $freeze, 'id' => $request->id, 'collapse' => 'subscription-' . $subscription->id,
                'data' => ['request_id' => $request->id, 'subscription_id' => $subscription->id, 'amount' => (int) round((float) $freeze->fee)]]);

            return $freeze;
        });
    }

    /**
     * The gym confirmed it collected the freeze fee in cash.
     *
     * @return array{fee: int, admin_share: int}
     */
    public function activate(SubscriptionFreeze $freeze, User $by): array
    {
        return DB::transaction(function () use ($freeze, $by) {
            $freeze       = SubscriptionFreeze::whereKey($freeze->id)->lockForUpdate()->first();
            $subscription = Subscription::with('gym')->whereKey($freeze->subscription_id)->lockForUpdate()->first();

            if (! $freeze || $freeze->status !== FreezeStatusEnum::PENDING_PAYMENT) {
                throw new BusinessException(__('This request was already handled.'));
            }

            $share = $this->adminShare((int) round((float) $freeze->fee));
            $this->wallet->deductCommission($subscription->gym, $share, $freeze,
                __('Freeze share — :name', ['name' => $subscription->trainee?->name]), WalletTransactionTypeEnum::FREEZE, true);

            $start = $freeze->starts_at->isPast() ? now() : $freeze->starts_at;
            $freeze->update(['status' => FreezeStatusEnum::ACTIVE, 'starts_at' => $start, 'ends_at' => $start->copy()->addDays($freeze->days)]);
            $subscription->update(['freeze_used' => true, 'ends_at' => $subscription->ends_at->copy()->addDays($freeze->days)]);

            $this->requests->close($freeze, GymRequestStatusEnum::CONFIRMED, $by);

            $fee  = (int) round((float) $freeze->fee);
            $opts = ['subject' => $freeze, 'collapse' => 'subscription-' . $subscription->id, 'data' => ['subscription_id' => $subscription->id]];
            Notifier::users($subscription->trainee, 'freeze_confirmed', [
                'gym'   => Notifier::name($subscription->gym),
                'days'  => $freeze->days,
                'from'  => Notifier::date($freeze->starts_at),
                'until' => Notifier::date($subscription->ends_at),
            ], $opts);
            Notifier::gym($subscription->gym, 'freeze_fee_recorded', ['fee' => $fee, 'share' => $share],
                ['subject' => $freeze, 'data' => ['amount' => $share]]);

            return ['fee' => (int) round((float) $freeze->fee), 'admin_share' => $share];
        });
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
     * POST /subscriptions/{id}/unfreeze — one button, two meanings.
     *
     * @return string the message to show
     */
    public function unfreeze(User $trainee, Subscription $subscription): string
    {
        $this->subscriptions->assertOwner($trainee, $subscription);

        return DB::transaction(function () use ($trainee, $subscription) {
            $subscription = Subscription::with('gym')->whereKey($subscription->id)->lockForUpdate()->first();
            $freeze = $subscription->freezes()->whereIn('status', [FreezeStatusEnum::PENDING_PAYMENT, FreezeStatusEnum::ACTIVE])
                ->where('ends_at', '>', now())->latest('id')->lockForUpdate()->first();

            if (! $freeze) {
                throw new BusinessException(__("This plan isn't frozen."));
            }

            // Not confirmed by the gym yet: withdraw it; the owner's request disappears.
            if ($freeze->status === FreezeStatusEnum::PENDING_PAYMENT) {
                $freeze->update(['status' => FreezeStatusEnum::CANCELLED]);
                GymRequest::where('requestable_type', $freeze->getMorphClass())->where('requestable_id', $freeze->id)->pending()->delete();

                Notifier::gym($subscription->gym, 'freeze_withdrawn', ['trainee' => $trainee->name],
                    ['subject' => $freeze, 'collapse' => 'subscription-' . $subscription->id]);

                return __('Freeze request withdrawn.');
            }

            // Confirmed (running or planned): end it now; the freeze stays used, the fee is not refunded,
            // and the frozen days not used are taken back from the end date.
            $usedDays   = $freeze->starts_at->isFuture() ? 0 : (int) ceil($freeze->starts_at->diffInHours(now()) / 24);
            $unusedDays = max(0, $freeze->days - $usedDays);

            $freeze->update(['status' => FreezeStatusEnum::ENDED_EARLY, 'ended_early_at' => now(), 'ends_at' => now()]);
            $subscription->update(['ends_at' => $subscription->ends_at->copy()->subDays($unusedDays)]);

            Notifier::gym($subscription->gym, 'freeze_ended_early', ['trainee' => $trainee->name], ['subject' => $freeze]);

            return __('Unfrozen — your plan is running again.');
        });
    }

    private function assertDays(int $days): void
    {
        if ($days < self::MIN_DAYS || $days > self::MAX_DAYS) {
            throw BusinessException::field('days', __('Pick between :min and :max days.', ['min' => self::MIN_DAYS, 'max' => self::MAX_DAYS]));
        }
    }
}
