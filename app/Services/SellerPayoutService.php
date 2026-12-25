<?php

namespace App\Services;

use App\Enums\GymRequestStatusEnum;
use App\Enums\GymRequestTypeEnum;
use App\Enums\SellerPayoutStatusEnum as Payout;
use App\Enums\SubscriptionSaleStatusEnum;
use App\Exceptions\BusinessException;
use App\Models\Gym;
use App\Models\GymRequest;
use App\Models\SubscriptionSale;
use App\Models\User;
use App\Support\ApiFormat as F;
use Illuminate\Support\Facades\DB;

/**
 * The seller's money of a resold plan, after the plan moved to the buyer:
 *
 *   to_pay → (gym: "I handed it over") → awaiting_seller → (seller: "I got it") → received
 *      │                                       └→ (seller: "I didn't") → disputed → the admin settles
 *      └→ (seller: "the gym won't pay me") → disputed, until the gym marks it paid or the admin settles
 *
 * Only the seller, or an admin settling it by hand, closes a sale; no reminder or job ever does.
 * The buyer has the plan already and is not part of any of this.
 */
class SellerPayoutService
{
    /** Days without an answer (or without paying) before the admin hears about it. */
    public const LATE_DAYS = 3;

    public function __construct(private GymRequestService $requests) {}

    /**
     * The gym says it handed the seller their money (price − seller fee).
     */
    public function markPaid(SubscriptionSale $sale, User $by): int
    {
        return DB::transaction(function () use ($sale, $by) {
            $sale = $this->lock($sale);
            if ($sale->status === SubscriptionSaleStatusEnum::PAID) {
                throw new BusinessException(__('Waiting for the buyer to approve the amount.'));
            }
            // a complaint made before the gym paid doesn't stop it from paying
            $status = $sale->payoutStatus();
            if ($status !== Payout::TO_PAY && ! ($status === Payout::DISPUTED && $sale->seller_paid_at === null)) {
                throw new BusinessException(__('This request was already handled.'));
            }

            $sale->update(['seller_paid_at' => now(), 'seller_confirmed_at' => null]
                + ($status === Payout::DISPUTED ? ['payout_resolved_at' => now(), 'payout_resolved_by' => null] : []));
            $this->requests->close($sale, GymRequestStatusEnum::CONFIRMED, $by);
            Notifier::handled(['resale_payout_disputed', 'resale_payout_late'], $sale, $by);
            Notifier::users($sale->seller, 'resale_payout_confirm', $this->params($sale), $this->opts($sale));

            return (int) round($sale->sellerOwed());
        });
    }

    /**
     * The seller got their money: the sale is closed. Also ends their own report (the gym paid after it).
     */
    public function confirm(User $seller, SubscriptionSale $sale): SubscriptionSale
    {
        $this->assertSeller($seller, $sale);

        return DB::transaction(function () use ($sale) {
            $sale   = $this->lock($sale);
            $status = $sale->payoutStatus();
            if ($status === Payout::RECEIVED) {
                return $sale;   // a double tap
            }
            if ($status === null || $status === Payout::TO_PAY) {
                throw new BusinessException(__("The gym hasn't marked your money as handed over yet."));
            }

            $sale->update(['seller_confirmed_at' => now(), 'seller_paid_at' => $sale->seller_paid_at ?? now()]
                + ($status === Payout::DISPUTED ? ['payout_resolved_at' => now(), 'payout_resolved_by' => null] : []));
            // paid without the gym marking it: nothing is left for the gym to do
            $this->requests->close($sale, GymRequestStatusEnum::CONFIRMED);
            Notifier::handled(['resale_payout_disputed', 'resale_payout_late'], $sale);
            Notifier::gym($sale->gym, 'resale_payout_received', $this->params($sale), $this->opts($sale));

            return $sale;
        });
    }

    /**
     * "I didn't get it", after the gym said it paid or while it hasn't: the gym and the admin hear
     * about it; the sale stays open. $received: the part they did get, when they got less.
     */
    public function report(User $seller, SubscriptionSale $sale, ?string $reason, ?int $received = null): SubscriptionSale
    {
        $this->assertSeller($seller, $sale);

        return DB::transaction(function () use ($sale, $reason, $received) {
            $sale   = $this->lock($sale);
            $status = $sale->payoutStatus();
            if ($status === Payout::DISPUTED) {
                return $sale;
            }
            if ($status === null) {
                throw new BusinessException(__("The plan hasn't been sold yet."));
            }
            if ($status === Payout::RECEIVED) {
                throw new BusinessException(__('You already confirmed you received your money.'));
            }

            if ($received !== null && $received >= (int) round($sale->sellerNet())) {
                throw BusinessException::field('received_amount', __("That's your full amount. If you got it, confirm it instead."));
            }

            $reason = trim((string) $reason) ?: null;
            // an amount said earlier stays when this report gives none
            $sale->update(['payout_received_amount' => $received ?? $sale->payout_received_amount,
                'payout_disputed_at' => now(), 'payout_dispute_reason' => $reason,
                'payout_resolved_at' => null, 'payout_resolved_by' => null]);

            $params = $this->params($sale) + ['reason' => Notifier::reason($reason), 'got' => $sale->payout_received_amount
                ? ['ar' => ' استلم ' . $sale->payout_received_amount . ' ج.م بس.', 'en' => ' They got only EGP ' . $sale->payout_received_amount . '.']
                : ['ar' => '', 'en' => ''], 'state' => $sale->seller_paid_at
                ? ['ar' => 'الجيم بيقول إنه سلّمها.', 'en' => 'The gym says it handed it over.']
                : ['ar' => 'الجيم لسه ما قالش إنه سلّمها.', 'en' => "The gym hasn't marked it as handed over."]];
            Notifier::handled('resale_payout_late', $sale);
            Notifier::gym($sale->gym, 'resale_payout_disputed', $params, $this->opts($sale));
            Notifier::admins('resale_payout_disputed', $params, $this->adminOpts($sale));

            return $sale;
        });
    }

    /**
     * The admin settles an unanswered or disputed payout. Paid: the sale is closed. Not paid: it is
     * back with the gym, which has to hand the money over and mark it again.
     */
    public function settle(SubscriptionSale $sale, User $admin, bool $paid): SubscriptionSale
    {
        return DB::transaction(function () use ($sale, $admin, $paid) {
            $sale = $this->lock($sale);
            if (! in_array($sale->payoutStatus(), [Payout::AWAITING_SELLER, Payout::DISPUTED], true)) {
                throw new BusinessException(__('This payout was already settled.'));
            }

            $opts = $this->opts($sale);
            $sale->update(['payout_resolved_at' => now(), 'payout_resolved_by' => $admin->id]
                + ($paid ? ['seller_confirmed_at' => now(), 'seller_paid_at' => $sale->seller_paid_at ?? now()] : ['seller_paid_at' => null]));

            if ($paid) {
                $this->requests->close($sale, GymRequestStatusEnum::CONFIRMED, $admin);
            } else {
                $this->requests->open(GymRequestTypeEnum::RESALE, $sale->gym, $sale->buyer, $sale, $sale->buyerTotal(),
                    __("Buys :seller's :plan", ['seller' => $sale->seller?->name, 'plan' => $sale->subscription?->type->label()]));
            }

            Notifier::handled(['resale_payout_disputed', 'resale_payout_late'], $sale, $admin);
            $key = $paid ? 'resale_payout_settled_paid' : 'resale_payout_settled_unpaid';
            Notifier::users($sale->seller, $key . '_seller', $this->params($sale), $opts);
            Notifier::gym($sale->gym, $key . '_gym', $this->params($sale), $opts);

            return $sale;
        });
    }

    /**
     * The gym's "Seller payouts" page: every payout still open, the ones waiting on the gym first,
     * oldest first.
     */
    public function openAt(Gym $gym): array
    {
        $sales = SubscriptionSale::with(['seller', 'buyer', 'subscription'])->where('gym_id', $gym->id)
            ->payoutOpen()->orderBy('transferred_at')->orderBy('id')->get();
        $requests = GymRequest::pending()->where('requestable_type', (new SubscriptionSale)->getMorphClass())
            ->whereIn('requestable_id', $sales->pluck('id'))->pluck('id', 'requestable_id');

        return $sales->map(fn (SubscriptionSale $s) => [
            'id'             => $s->id,
            // the pending request the gym confirms to mark it paid (also after an early complaint); null once it did
            'request_id'     => $requests[$s->id] ?? null,
            'status'         => $s->payoutStatus()->value,
            'seller_name'    => (string) $s->seller?->name,
            'buyer_name'     => (string) $s->buyer?->name,
            'plan_summary'   => $s->subscription->type->label() . ' · ' . $s->subscription->tier->label(),
            'amount'         => (int) round($s->sellerNet()),
            // the part the seller said they got
            'received_amount' => $s->payout_received_amount,
            'sold_at'        => F::timestamp($s->transferred_at),
            'paid_at'        => F::timestamp($s->seller_paid_at),
            'disputed_at'    => $s->payoutStatus() === Payout::DISPUTED ? F::timestamp($s->payout_disputed_at) : null,
            'dispute_reason' => $s->payoutStatus() === Payout::DISPUTED ? $s->payout_dispute_reason : null,
        ])->values()->all();
    }

    /**
     * Daily: the seller is reminded while they haven't answered, and after LATE_DAYS an unanswered
     * or unpaid payout goes to the admin. Nothing is ever confirmed here.
     */
    public function remind(string $today): void
    {
        SubscriptionSale::with(['gym', 'seller', 'buyer', 'subscription'])->payoutOpen()->get()
            ->each(function (SubscriptionSale $sale) use ($today) {
                $status = $sale->payoutStatus();
                if ($status === Payout::DISPUTED) {
                    return;   // already with the admin
                }
                $since = $status === Payout::TO_PAY ? ($sale->payout_resolved_at ?? $sale->transferred_at) : $sale->seller_paid_at;
                if ($since === null) {
                    return;
                }

                if ($status === Payout::AWAITING_SELLER && $since->lte(now()->subDay())) {
                    Notifier::users($sale->seller, 'resale_payout_reminder', $this->params($sale),
                        ['suffix' => $today] + $this->opts($sale));
                }
                if ($since->lte(now()->subDays(self::LATE_DAYS))) {
                    Notifier::admins('resale_payout_late', $this->params($sale) + [
                        'state' => $status === Payout::TO_PAY
                            ? ['ar' => 'الجيم لسه ما سلّمش الفلوس', 'en' => "the gym hasn't paid yet"]
                            : ['ar' => 'البائع لسه ما ردّش', 'en' => "the seller hasn't answered"],
                    ], ['suffix' => $status->value . '-' . $since->timestamp] + $this->adminOpts($sale));
                }
            });
    }

    private function lock(SubscriptionSale $sale): SubscriptionSale
    {
        return SubscriptionSale::with(['gym', 'subscription', 'seller', 'buyer'])->whereKey($sale->id)->lockForUpdate()->first();
    }

    private function assertSeller(User $seller, SubscriptionSale $sale): void
    {
        if ($sale->seller_id !== $seller->id) {
            throw BusinessException::notFound(__('Listing not found.'));
        }
    }

    private function params(SubscriptionSale $sale): array
    {
        return [
            'sale'       => $sale->id,
            'seller'     => (string) $sale->seller?->name,
            'plan'       => Notifier::label('enums.' . $sale->subscription->type->value),
            'gym'        => Notifier::name($sale->gym),
            'seller_net' => (int) round($sale->sellerNet()),
            'owed'       => (int) round($sale->sellerOwed()),
        ];
    }

    /** One notice per time the gym marked it paid and per complaint (both can happen again after the admin settles). */
    private function opts(SubscriptionSale $sale): array
    {
        return ['subject' => $sale, 'suffix' => 'payout-' . $sale->seller_paid_at?->timestamp . '-' . $sale->payout_disputed_at?->timestamp, 'collapse' => 'listing-' . $sale->id,
            'data' => ['listing_id' => $sale->id, 'amount' => (int) round($sale->sellerNet())]];
    }

    private function adminOpts(SubscriptionSale $sale): array
    {
        return ['route_params' => ['payout' => 'open', 'gym_id' => $sale->gym_id]] + $this->opts($sale);
    }
}
