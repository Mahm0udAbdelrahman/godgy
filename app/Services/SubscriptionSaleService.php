<?php

namespace App\Services;

use App\Enums\FreezeStatusEnum;
use App\Enums\GymRequestStatusEnum;
use App\Enums\GymRequestTypeEnum;
use App\Enums\SubscriptionSaleStatusEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Exceptions\BusinessException;
use App\Models\GymRequest;
use App\Models\NegotiationOffer;
use App\Models\ResaleTrial;
use App\Models\Subscription;
use App\Models\SubscriptionSale;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Plan resale market (contract §4.10, §9.3).
 *  - the seller lists the plan at 1 … plan price; the buyer pays seller_price + buyer_fee
 *    (buyer_fee = round(price × sale_buyer_fee_rate)); the gym keeps the seller fee
 *  - one trial visit per listing per buyer; 3 price offers per buyer, accepted at
 *    >= resale_min_accept_percent of the asking price, which reserves the listing
 *  - no gym approval: reception walks the reserved sale through 4 handover steps
 *    buyer_visited → buyer_paid → seller_paid → transferred, then the plan moves to the buyer
 */
class SubscriptionSaleService
{
    public const STEPS = ['buyer_visited', 'buyer_paid', 'seller_paid', 'transferred'];

    /** step => column that stamps it */
    private const STEP_COLUMNS = [
        'buyer_visited' => 'visit_used_at',
        'buyer_paid'    => 'gym_confirmed_at',
        'seller_paid'   => 'seller_paid_at',
        'transferred'   => 'transferred_at',
    ];

    public function __construct(
        private GymRules $rules,
        private SettingService $settings,
        private WalletService $wallet,
        private GymRequestService $requests,
    ) {}

    public static function relations(): array
    {
        return ['gym.region', 'subscription', 'trials'];
    }

    /**
     * Default: active listings (own ones included, flagged is_mine). mine=1: the caller's own, any status but withdrawn.
     */
    public function listings(User $viewer, array $filters, int $perPage)
    {
        $mine = filter_var($filters['mine'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return SubscriptionSale::with(self::relations())
            ->when($mine,
                fn ($q) => $q->where('seller_id', $viewer->id)->where('status', '!=', SubscriptionSaleStatusEnum::CANCELLED),
                fn ($q) => $q->where('status', SubscriptionSaleStatusEnum::LISTED)
                    ->whereHas('gym', fn ($g) => $g->visible()->where('sale_enabled', true)))
            ->when($filters['area_id'] ?? null, fn ($q, $v) => $q->whereHas('gym', fn ($g) => $g->where('region_id', $v)))
            ->when($filters['plan_kind'] ?? null, fn ($q, $v) => $q->whereHas('subscription', fn ($s) => $s->where('type', $v)))
            ->when($filters['window'] ?? null, fn ($q, $v) => $q->whereHas('subscription', fn ($s) => $s->where('tier', $v)))
            ->when($filters['max_price'] ?? null, fn ($q, $v) => $q->whereRaw('app_price + ROUND(app_price * buyer_fee_rate / 100) <= ?', [$v]))
            ->when(trim((string) ($filters['q'] ?? '')), fn ($q, $v) => $q->whereHas('gym', fn ($g) => $g->where(fn ($w) => $w
                ->where('name_ar', 'like', "%$v%")->orWhere('name_en', 'like', "%$v%")
                ->orWhereHas('region', fn ($r) => $r->where('name_ar', 'like', "%$v%")->orWhere('name_en', 'like', "%$v%")))))
            ->latest()
            ->paginate($perPage);
    }

    public function sell(User $seller, Subscription $subscription, int $askingPrice): SubscriptionSale
    {
        if ($subscription->trainee_id !== $seller->id) {
            throw BusinessException::notFound(__('Plan not found.'));
        }

        $max = (int) round((float) $subscription->price);
        if ($askingPrice < 1 || $askingPrice > $max) {
            throw BusinessException::field('asking_price', __('Ask between EGP 1 and EGP :price.', ['price' => $max]));
        }

        $this->rules->assertFeature($subscription->gym, 'sale');

        return DB::transaction(function () use ($seller, $subscription, $askingPrice) {
            $subscription = Subscription::whereKey($subscription->id)->lockForUpdate()->first();

            if ($subscription->status !== SubscriptionStatusEnum::ACTIVE || $subscription->remainingDays() < 1) {
                throw new BusinessException(__('Only an active plan can be sold.'));
            }

            $frozen = $subscription->freezes()->where(fn ($q) => $q
                ->where('status', FreezeStatusEnum::AWAITING_UNFREEZE)
                ->orWhere(fn ($q) => $q->whereIn('status', [FreezeStatusEnum::ACTIVE, FreezeStatusEnum::PENDING_PAYMENT])
                    ->where(fn ($q) => $q->where('ends_at', '>', now())->orWhere('fee_status', \App\Models\SubscriptionFreeze::FEE_OWED))))
                ->exists();
            if ($frozen) {
                throw new BusinessException(__('A frozen plan, or one with a freeze request, cannot be sold.'));
            }

            if ($subscription->sales()->whereIn('status', [SubscriptionSaleStatusEnum::LISTED, SubscriptionSaleStatusEnum::RESERVED, SubscriptionSaleStatusEnum::PAID])->exists()) {
                throw new BusinessException(__('This plan is already on the market.'));
            }

            $sale = SubscriptionSale::create([
                'subscription_id'    => $subscription->id,
                'seller_id'          => $seller->id,
                'gym_id'             => $subscription->gym_id,
                'remaining_days'     => $subscription->remainingDays(),
                'app_price'          => $askingPrice,
                'min_accepted_price' => round($askingPrice * (float) $this->settings->get('resale_min_accept_percent') / 100),
                'seller_fee_rate'    => $this->settings->get('sale_seller_fee_rate'),
                'buyer_fee_rate'     => $this->settings->get('sale_buyer_fee_rate'),
                'status'             => SubscriptionSaleStatusEnum::LISTED,
            ]);

            $params = [
                'seller' => $seller->name,
                'plan'   => Notifier::label('enums.' . $subscription->type->value),
                'gym'    => Notifier::name($subscription->gym),
                'price'  => $askingPrice,
                'until'  => Notifier::date($subscription->ends_at),
            ];
            $opts = ['subject' => $sale, 'data' => ['listing_id' => $sale->id, 'amount' => $askingPrice]];
            Notifier::users($seller, 'market', $params, $opts);
            Notifier::gym($subscription->gym, 'resale_listed', $params, $opts);

            return $sale;
        });
    }

    /**
     * The seller withdraws the listing; the plan is back to active.
     */
    public function withdraw(User $seller, SubscriptionSale $sale): void
    {
        if ($sale->seller_id !== $seller->id) {
            throw BusinessException::forbidden(__('Only the seller can withdraw a listing.'));
        }

        DB::transaction(function () use ($sale, $seller) {
            $sale = SubscriptionSale::with(['gym', 'subscription', 'buyer'])->whereKey($sale->id)->lockForUpdate()->first();
            if (! in_array($sale->status, [SubscriptionSaleStatusEnum::LISTED, SubscriptionSaleStatusEnum::RESERVED], true)) {
                throw new BusinessException(__('This listing can no longer be withdrawn.'));
            }
            $reserved = $sale->status === SubscriptionSaleStatusEnum::RESERVED;

            $this->releaseOffer($sale);
            GymRequest::where('requestable_type', $sale->getMorphClass())->where('requestable_id', $sale->id)->pending()->delete();
            $sale->update(['status' => SubscriptionSaleStatusEnum::CANCELLED]);

            // a reserved plan: the buyer must not pay for it, and reception drops the handover
            if ($reserved) {
                $params = ['seller' => $seller->name, 'plan' => Notifier::label('enums.' . $sale->subscription->type->value), 'gym' => Notifier::name($sale->gym)];
                $opts   = ['subject' => $sale, 'data' => ['listing_id' => $sale->id]];
                Notifier::users($sale->buyer, 'listing_withdrawn', $params, $opts);
                Notifier::gym($sale->gym, 'listing_withdrawn_gym', $params, $opts);
            }
        });
    }

    /**
     * One trial visit per listing per buyer (TrialPass). Does not reserve the listing.
     */
    public function trial(User $buyer, SubscriptionSale $sale): ResaleTrial
    {
        return DB::transaction(function () use ($buyer, $sale) {
            $sale = SubscriptionSale::with('gym')->whereKey($sale->id)->lockForUpdate()->first();

            if ($sale->status !== SubscriptionSaleStatusEnum::LISTED) {
                throw BusinessException::notFound(__('Listing not found.'));
            }
            if ($sale->seller_id === $buyer->id) {
                throw new BusinessException(__("You can't take a trial of your own plan."));
            }
            if ($sale->trials()->where('buyer_id', $buyer->id)->exists()) {
                throw new BusinessException(__('You already used the trial visit of this listing.'));
            }

            $this->rules->assertFeature($sale->gym, 'sale');
            $this->rules->assertAcceptsTrainees($sale->gym);

            $trial = $sale->trials()->create([
                'buyer_id' => $buyer->id,
                'code'     => CodeGenerator::unique('resale_trials', 'code', 5, 'TR-'),
            ]);

            $opts = ['subject' => $trial, 'data' => ['listing_id' => $sale->id]];
            Notifier::users($sale->seller, 'listing_trial_used', ['gym' => Notifier::name($sale->gym)], $opts);
            Notifier::gym($sale->gym, 'resale_trial', ['seller' => $sale->seller?->name, 'code' => $trial->code], $opts);

            return $trial;
        });
    }

    /**
     * An accepted price offer reserves the listing for the buyer and opens the gym's
     * resale request (handover steps). Runs inside the offer's transaction.
     */
    public function reserve(SubscriptionSale $sale, User $buyer, int $price, ?NegotiationOffer $offer = null): void
    {
        $fees = $this->fees($price, (float) $sale->seller_fee_rate, (float) $sale->buyer_fee_rate);
        $trial = $sale->trials()->where('buyer_id', $buyer->id)->first();

        $sale->update([
            'buyer_id'             => $buyer->id,
            'negotiation_offer_id' => $offer?->id,
            'agreed_price'         => $price,
            'seller_fee'           => $fees['seller_fee'],
            'buyer_fee'            => $fees['buyer_fee'],
            'visit_code'           => $trial?->code,
            'visit_used_at'        => $trial?->used_at,
            'status'               => SubscriptionSaleStatusEnum::RESERVED,
        ]);
        $offer?->update(['used_at' => now()]);

        $request = $this->requests->open(GymRequestTypeEnum::RESALE, $sale->gym, $buyer, $sale, $fees['buyer_total'],
            __("Buys :seller's :plan", ['seller' => $sale->seller?->name, 'plan' => $sale->subscription?->type->label()]));

        $params = [
            'buyer'       => $buyer->name,
            'seller'      => $sale->seller?->name,
            'plan'        => Notifier::label('enums.' . $sale->subscription->type->value),
            'gym'         => Notifier::name($sale->gym),
            'price'       => (int) $price,
            'buyer_total' => (int) $fees['buyer_total'],
            'seller_net'  => (int) $fees['seller_net'],
        ];
        // a listing can be reserved again after the gym stopped a sale: one notice per reservation
        $opts = ['subject' => $sale, 'suffix' => (string) ($offer?->id ?? $buyer->id), 'collapse' => 'listing-' . $sale->id,
            'data' => ['listing_id' => $sale->id, 'request_id' => $request->id]];
        Notifier::users($sale->seller, 'listing_reserved', $params, $opts);
        Notifier::users($buyer, 'listing_reserved_buyer', $params, $opts);
        Notifier::gym($sale->gym, 'resale_reserved', $params, $opts + ['id' => $request->id]);
    }

    /**
     * The step waiting on reception, or null once the sale is complete.
     */
    public function currentStep(SubscriptionSale $sale): ?string
    {
        foreach (self::STEP_COLUMNS as $step => $column) {
            if (! $sale->{$column}) {
                return $step;
            }
        }

        return null;
    }

    public function stepDates(SubscriptionSale $sale): array
    {
        return array_map(fn ($column) => $sale->{$column}, array_values(self::STEP_COLUMNS));
    }

    /**
     * Reception finishes the current step. The last step debits GODGY's share (the buyer fee)
     * from the owner's package and moves the plan to the buyer.
     *
     * @return array{sale: SubscriptionSale, completed: bool, admin_share: int}
     */
    public function advance(SubscriptionSale $sale, User $by): array
    {
        return DB::transaction(function () use ($sale, $by) {
            $sale = SubscriptionSale::with(['gym', 'subscription'])->whereKey($sale->id)->lockForUpdate()->first();
            if (! in_array($sale->status, [SubscriptionSaleStatusEnum::RESERVED, SubscriptionSaleStatusEnum::PAID], true)) {
                throw new BusinessException(__('This request was already handled.'));
            }

            $step = $this->currentStep($sale);
            $sale->{self::STEP_COLUMNS[$step]} = now();

            if ($step === 'buyer_visited') {
                ResaleTrial::where('subscription_sale_id', $sale->id)->where('buyer_id', $sale->buyer_id)->whereNull('used_at')->update(['used_at' => now()]);
            }
            if ($step === 'buyer_paid') {
                $sale->status             = SubscriptionSaleStatusEnum::PAID;
                $sale->buyer_confirmed_at = now();
            }
            $sale->save();

            $opts = ['subject' => $sale, 'suffix' => (string) ($sale->negotiation_offer_id ?? $sale->buyer_id), 'collapse' => 'listing-' . $sale->id,
                'data' => ['listing_id' => $sale->id]];
            $plan = Notifier::label('enums.' . $sale->subscription->type->value);

            if ($step === 'buyer_paid') {
                Notifier::users($sale->seller, 'resale_buyer_paid', [
                    'gym'        => Notifier::name($sale->gym),
                    'seller_net' => (int) round((float) $sale->agreed_price - (float) $sale->seller_fee),
                ], $opts);
            }
            if ($step !== 'transferred') {
                return ['sale' => $sale, 'completed' => false, 'admin_share' => 0];
            }

            $adminShare = (int) round((float) $sale->buyer_fee);
            $this->wallet->deductCommission($sale->gym, $adminShare, $sale,
                __('Resale fees — :name', ['name' => $sale->buyer?->name]), WalletTransactionTypeEnum::SALE, true);

            $original = Subscription::whereKey($sale->subscription_id)->lockForUpdate()->first();
            Subscription::create([
                'trainee_id'           => $sale->buyer_id,
                'gym_id'               => $original->gym_id,
                'subscription_plan_id' => $original->subscription_plan_id,
                'parent_id'            => $original->id,
                'type'                 => $original->type,
                'duration_days'        => $original->duration_days,
                'tier'                 => $original->tier,
                'window_starts_at'     => $original->window_starts_at,
                'window_ends_at'       => $original->window_ends_at,
                'price'                => $sale->agreed_price,
                'status'               => SubscriptionStatusEnum::ACTIVE,
                'starts_at'            => $original->starts_at,
                'ends_at'              => $original->ends_at,
                'freeze_used'          => $original->freeze_used,
            ]);
            $original->update(['status' => SubscriptionStatusEnum::SOLD]);

            $sale->update(['status' => SubscriptionSaleStatusEnum::COMPLETED, 'seller_confirmed_at' => now()]);
            $this->requests->close($sale, GymRequestStatusEnum::CONFIRMED, $by);

            $params = ['plan' => $plan, 'gym' => Notifier::name($sale->gym), 'price' => (int) round((float) $sale->agreed_price),
                'until' => Notifier::date($original->ends_at), 'share' => $adminShare];
            Notifier::users($sale->buyer, 'resale_completed_buyer', $params, $opts);
            Notifier::users($sale->seller, 'resale_completed_seller', $params, $opts);
            Notifier::gym($sale->gym, 'resale_fee_recorded', $params, ['subject' => $sale, 'data' => ['amount' => $adminShare]]);

            return ['sale' => $sale->fresh(), 'completed' => true, 'admin_share' => $adminShare];
        });
    }

    /**
     * The gym stops a reserved sale (any step): the listing goes back to the market.
     */
    public function gymReject(SubscriptionSale $sale): void
    {
        if (! in_array($sale->status, [SubscriptionSaleStatusEnum::RESERVED, SubscriptionSaleStatusEnum::PAID], true)) {
            throw new BusinessException(__('This request was already handled.'));
        }

        $sale->loadMissing(['buyer', 'seller', 'gym', 'subscription']);
        $buyer   = $sale->buyer;
        $step    = $this->currentStep($sale);
        $paid    = $sale->gym_confirmed_at !== null;   // the buyer's cash already moved
        $attempt = $sale->negotiation_offer_id ?? $sale->buyer_id;

        $this->releaseOffer($sale);
        $sale->update([
            'buyer_id' => null, 'negotiation_offer_id' => null, 'agreed_price' => null, 'seller_fee' => 0, 'buyer_fee' => 0,
            'visit_code' => null, 'visit_used_at' => null, 'gym_confirmed_at' => null, 'buyer_confirmed_at' => null,
            'seller_paid_at' => null, 'transferred_at' => null, 'status' => SubscriptionSaleStatusEnum::LISTED,
        ]);

        // one notice per reservation that was stopped (the listing may be reserved again later)
        $params = ['plan' => Notifier::label('enums.' . $sale->subscription->type->value), 'gym' => Notifier::name($sale->gym)];
        $opts   = ['subject' => $sale, 'suffix' => (string) $attempt, 'collapse' => 'listing-' . $sale->id, 'data' => ['listing_id' => $sale->id]];
        Notifier::users($buyer, 'resale_cancelled_buyer', $params, $opts);
        Notifier::users($sale->seller, 'resale_cancelled_seller', $params, $opts);

        if ($paid) {
            Notifier::admins('resale_cancelled', $params + ['sale' => $sale->id, 'step' => (string) $step, 'buyer' => (string) $buyer?->name],
                ['subject' => $sale, 'suffix' => (string) $attempt, 'data' => ['listing_id' => $sale->id]]);
        }
    }

    public function fees(float $price, ?float $sellerRate = null, ?float $buyerRate = null): array
    {
        $sellerRate = $sellerRate ?? (float) $this->settings->get('sale_seller_fee_rate');
        $buyerRate  = $buyerRate ?? (float) $this->settings->get('sale_buyer_fee_rate');
        $sellerFee  = round($price * $sellerRate / 100);
        $buyerFee   = round($price * $buyerRate / 100);

        return [
            'price'       => $price,
            'seller_fee'  => $sellerFee,
            'buyer_fee'   => $buyerFee,
            'buyer_total' => $price + $buyerFee,
            'seller_net'  => $price - $sellerFee,
        ];
    }

    private function releaseOffer(SubscriptionSale $sale): void
    {
        if ($sale->negotiation_offer_id) {
            NegotiationOffer::whereKey($sale->negotiation_offer_id)->update(['used_at' => null]);
        }
    }
}
