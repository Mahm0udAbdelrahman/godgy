<?php

namespace App\Services\Api;

use App\Enums\GymRequestTypeEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Exceptions\BusinessException;
use App\Models\Subscription;
use App\Models\User;
use App\Services\GymRequestService;
use App\Services\GymRules;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;

/**
 * Trainee subscriptions. New subscriptions are bought by booking a monthly / quarterly
 * service (BookingService); this service lists them and handles renewal.
 */
class SubscriptionService
{
    public function __construct(private GymRules $rules, private GymRequestService $requests) {}

    public function list(User $trainee)
    {
        return $trainee->subscriptions()
            ->with(self::relations())
            ->whereIn('status', [SubscriptionStatusEnum::ACTIVE, SubscriptionStatusEnum::EXPIRED, SubscriptionStatusEnum::PENDING_PAYMENT])
            ->latest()
            ->get();
    }

    public static function relations(): array
    {
        return ['gym', 'plan.service', 'freezes', 'sales'];
    }

    /**
     * Renew at the same plan, window and current price; starts when the running one ends.
     * The gym confirms the cash from its requests queue.
     */
    public function renew(User $trainee, Subscription $subscription): Subscription
    {
        $this->assertOwner($trainee, $subscription);

        $plan = $subscription->plan;
        if (! in_array($subscription->status, [SubscriptionStatusEnum::ACTIVE, SubscriptionStatusEnum::EXPIRED], true) || ! $plan || ! $plan->isAvailable()) {
            throw new BusinessException(__("This plan can't be renewed."));
        }
        if ($subscription->sales()->whereIn('status', [\App\Enums\SubscriptionSaleStatusEnum::LISTED, \App\Enums\SubscriptionSaleStatusEnum::RESERVED, \App\Enums\SubscriptionSaleStatusEnum::PAID])->exists()) {
            throw new BusinessException(__('A plan on the market cannot be renewed.'));
        }
        $this->rules->assertAcceptsTrainees($subscription->gym);

        if (Subscription::where('parent_id', $subscription->id)->where('status', SubscriptionStatusEnum::PENDING_PAYMENT)->exists()) {
            throw new BusinessException(__('A renewal is already waiting for the gym.'));
        }

        return DB::transaction(function () use ($trainee, $subscription, $plan) {
            $price = $plan->finalPrice($subscription->tier) ?? (float) $subscription->price;

            $renewal = Subscription::create([
                'trainee_id'           => $trainee->id,
                'gym_id'               => $subscription->gym_id,
                'subscription_plan_id' => $plan->id,
                'parent_id'            => $subscription->id,
                'type'                 => $subscription->type,
                'duration_days'        => $plan->duration_days,
                'tier'                 => $subscription->tier,
                'window_starts_at'     => $subscription->window_starts_at,
                'window_ends_at'       => $subscription->window_ends_at,
                'price'                => $price,
                'status'               => SubscriptionStatusEnum::PENDING_PAYMENT,
                'requested_start_at'   => $subscription->ends_at && $subscription->ends_at->isFuture() ? $subscription->ends_at : now(),
            ]);

            $this->requests->open(GymRequestTypeEnum::SUBSCRIPTION, $subscription->gym, $trainee, $renewal, $price,
                __('Renewal · :plan · :window', ['plan' => $plan->displayName(), 'window' => $subscription->tier->label()]));

            Notifier::gym($subscription->gym, 'subscription_requested', [
                'trainee' => $trainee->name,
                'plan'    => Notifier::label('enums.' . $subscription->type->value),
                'amount'  => (int) round((float) $price),
            ], ['subject' => $renewal, 'data' => ['subscription_id' => $renewal->id, 'amount' => (int) round((float) $price)]]);

            return $subscription->fresh();
        });
    }

    public function assertOwner(User $trainee, Subscription $subscription): void
    {
        if ($subscription->trainee_id !== $trainee->id) {
            throw BusinessException::notFound(__('Plan not found.'));
        }
    }
}
