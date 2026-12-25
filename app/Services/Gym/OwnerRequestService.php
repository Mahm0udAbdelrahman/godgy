<?php

namespace App\Services\Gym;

use App\Enums\BookingStatusEnum;
use App\Enums\FreezeStatusEnum;
use App\Enums\GymRequestStatusEnum;
use App\Enums\GymRequestTypeEnum;
use App\Enums\StaffPermissionEnum;
use App\Enums\SubscriptionSaleStatusEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Exceptions\BusinessException;
use App\Models\Booking;
use App\Models\Gym;
use App\Models\GymBlock;
use App\Models\GymMembership;
use App\Models\GymRequest;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\SubscriptionSale;
use App\Models\User;
use App\Services\Api\BookingService;
use App\Services\Api\FreezeService;
use App\Services\CashPaymentService;
use App\Services\CommissionService;
use App\Services\GymRequestService;
use App\Services\Notifier;
use App\Services\SellerPayoutService;
use App\Services\SubscriptionSaleService;
use App\Services\WalletService;
use App\Support\ApiFormat as F;
use App\Support\GymFacts;
use Illuminate\Support\Facades\DB;

/**
 * Owner "pending requests" and the Orders tab (contract §7.6, §8.3, §9.2–§9.4):
 *  - booking: a waiting booking, confirmed with the trainee's code (same effect as reception's confirm)
 *  - membership: a trainee asking to join; no money moves
 *  - freeze / subscription: wait for the gym to collect the cash
 *  - resale: confirmed like a booking — confirm with the buyer's code takes the cash (platform fee
 *    from the package), the buyer approves and the plan moves; confirm again says the gym handed the
 *    seller their money, and the seller confirms it (SellerPayoutService).
 *    A sale reserved before 2026-12-20 walks the old handover steps (advance)
 * A handled request answers 404 on GET and 409 on every write.
 */
class OwnerRequestService
{
    public function __construct(
        private CashPaymentService $payments,
        private FreezeService $freezes,
        private SubscriptionSaleService $sales,
        private GymRequestService $requests,
        private WalletService $wallet,
        private CommissionService $commission,
        private ReceptionService $reception,
        private BookingService $bookings,
        private SellerPayoutService $payouts,
    ) {}

    public function list(User $user, int $gymId, ?int $branchId, ?string $type, int $perPage)
    {
        return GymRequest::with(['trainee.city', 'trainee.region', 'requestable'])->pending()
            ->where('gym_id', $gymId)
            // a booking row stays only while nobody checked the booking in: a visit for today or
            // tomorrow, a plan's purchase until reception starts it (it is bought on any day)
            ->where(fn ($q) => $q->where('type', '!=', GymRequestTypeEnum::BOOKING)
                ->orWhereHasMorph('requestable', [Booking::class], fn ($b) => $b
                    ->whereIn('status', [BookingStatusEnum::BOOKED, BookingStatusEnum::CHECKED_IN])
                    ->where(fn ($d) => $d->whereNotNull('subscription_id')->orWhereNotNull('resale_trial_id')
                        ->orWhereDate('booking_date', '>=', GymFacts::today()))))
            ->when($branchId, fn ($q, $v) => $q->where(fn ($b) => $b->where('branch_id', $v)->orWhereNull('branch_id')))
            ->when($type, fn ($q, $v) => $q->where('type', $v))
            ->latest()
            ->paginate($perPage);
    }

    /**
     * The request if it is still pending and the user may handle it, else 404 / 409 / 403.
     */
    public function find(GymRequest $request, User $user, bool $write): GymRequest
    {
        if (! $user->accessibleGymIds() || ! in_array($request->gym_id, $user->accessibleGymIds(), true)) {
            throw BusinessException::notFound(__('This request was already handled.'));
        }
        if (! $user->canInGym($request->gym, StaffPermissionEnum::CONFIRM_FREEZE_RESALE->value)) {
            throw BusinessException::forbidden(__("You don't have permission for this."));
        }
        if ($request->status !== GymRequestStatusEnum::PENDING) {
            throw $write
                ? new BusinessException(__('This request was already handled.'))
                : BusinessException::notFound(__('This request was already handled.'));
        }

        return $request;
    }

    /**
     * @return string the message to show
     */
    public function confirm(GymRequest $request, User $user, ?string $code = null): string
    {
        $item = $request->requestable;

        return match (true) {
            $request->type === GymRequestTypeEnum::RESALE => $this->confirmResale($item, $request, $user, $code),
            $request->type === GymRequestTypeEnum::UNFREEZE => $this->confirmUnfreeze($item, $user),
            // freezes start on their own now; a legacy request has nothing left to confirm
            $request->type === GymRequestTypeEnum::FREEZE => throw new BusinessException(__('This request was already handled.')),
            $item instanceof GymMembership                => $this->confirmMembership($item, $user),
            $item instanceof Booking                      => $this->confirmBooking($item, $request, $user, $code),
            default                                       => $this->confirmRenewal($item, $user),
        };
    }

    /**
     * @return string the message to show
     */
    public function reject(GymRequest $request, User $user, ?string $reason): string
    {
        $item = $request->requestable;

        DB::transaction(function () use ($request, $item, $user, $reason) {
            $request = GymRequest::whereKey($request->id)->lockForUpdate()->first();
            if (! $request || $request->status !== GymRequestStatusEnum::PENDING) {
                throw new BusinessException(__('This request was already handled.'));
            }

            if ($item instanceof Booking) {
                $booking = Booking::whereKey($item->id)->lockForUpdate()->first();
                if ($booking->status !== BookingStatusEnum::BOOKED) {
                    throw new BusinessException(__('This request was already handled.'));
                }
                $this->bookings->release($booking);
            } elseif ($item instanceof GymMembership) {
                $item->update(['status' => GymMembership::REJECTED, 'handled_at' => now()]);
            } elseif ($item instanceof Subscription) {
                $item->update(['status' => SubscriptionStatusEnum::CANCELLED]);
            } elseif ($item instanceof SubscriptionFreeze && $request->type === GymRequestTypeEnum::FREEZE) {
                $item->update(['status' => FreezeStatusEnum::CANCELLED]);
                // an `unfreeze` refused (fee not paid): the plan stays frozen, the trainee can ask again
            } elseif ($item instanceof SubscriptionSale) {
                $this->sales->gymReject($item);
            }

            $this->requests->close($item, GymRequestStatusEnum::REJECTED, $user, $reason);
        });

        $this->notifyRejected($request, $item, $reason);

        return $item instanceof Booking
            ? __('Booking cancelled — the trainee was told.')
            : __('Rejected — the trainee was told.');
    }

    /**
     * The trainee is told the gym's answer (a resale is told inside SubscriptionSaleService::gymReject).
     */
    private function notifyRejected(GymRequest $request, mixed $item, ?string $reason): void
    {
        $gym    = $request->gym;
        $params = ['gym' => Notifier::name($gym), 'reason' => Notifier::reason($reason)];

        match (true) {
            $item instanceof Booking => Notifier::users($request->trainee, 'booking_cancelled',
                $params + ['service' => BookingService::serviceName($item), 'day' => Notifier::day($item->booking_date)],
                ['subject' => $item, 'data' => ['booking_id' => $item->id]]),
            $item instanceof GymMembership => Notifier::users($request->trainee, 'membership_declined', $params,
                ['subject' => $item, 'gym' => $gym]),
            $item instanceof Subscription => Notifier::users($request->trainee, 'subscription_rejected',
                $params + ['plan' => Notifier::label('enums.' . $item->type->value)],
                ['subject' => $item, 'data' => ['subscription_id' => $item->id]]),
            $item instanceof SubscriptionFreeze => Notifier::users($request->trainee,
                $request->type === GymRequestTypeEnum::UNFREEZE ? 'unfreeze_rejected' : 'freeze_rejected', $params,
                ['subject' => $item, 'data' => ['subscription_id' => $item->subscription_id]]),
            default => null,
        };
    }

    /**
     * Resale only: finish the step waiting on reception.
     *
     * @return array{0: GymRequest, 1: string}
     */
    public function advance(GymRequest $request, User $user): array
    {
        if ($request->type !== GymRequestTypeEnum::RESALE) {
            throw BusinessException::field('type', __('Only a plan sale moves step by step.'));
        }

        $result = $this->sales->advance($request->requestable, $user);

        $message = $result['completed']
            ? __('Sale complete — EGP :amount taken from your package.', ['amount' => $result['admin_share']])
            : __('Step done.');

        return [$request->fresh(), $message];
    }

    /**
     * PendingRequest (list row).
     */
    public function row(GymRequest $request): array
    {
        $item    = $request->requestable;
        $trainee = $request->trainee;

        $row = [
            'id'           => $request->id,
            'type'         => $request->type->value,
            'trainee_name' => (string) $trainee?->name,
            'description'  => $this->description($request),
            'amount'       => $request->type === GymRequestTypeEnum::MEMBERSHIP ? 0 : F::money($request->amount),
            'created_at'   => F::timestamp($request->created_at),
            'trainee_id'   => $trainee?->id,
        ];

        if ($item instanceof Booking) {
            $item->loadMissing('gymService.service', 'gymOffer');
            $row += [
                'trainee_rating' => $this->reception->traineeRating($trainee),
                'reference'      => 'BK-' . $item->id,
                'service_name'   => $item->isTrial() ? __('Trial visit') : ($item->gymOffer?->title ?? (string) $item->gymService?->displayName()),
                // visit | plan | resale | trial (a free trial visit of a listed plan)
                'kind'           => $item->isTrial() ? 'trial' : ($item->subscription_sale_id ? 'resale' : ($item->subscription_id ? 'plan' : 'visit')),
                'window'         => $item->tier?->value,
                'window_from'    => F::time($item->window_starts_at),
                'window_to'      => F::time($item->window_ends_at),
                'date'           => F::date($item->booking_date),
            ];
        } elseif ($item instanceof GymMembership) {
            $trainee?->loadMissing('city', 'region');
            $row += [
                'trainee_rating' => $this->reception->traineeRating($trainee),
                'height_cm'      => $trainee?->height ? (int) $trainee->height : null,
                'weight_kg'      => $trainee?->weight ? (int) round((float) $trainee->weight) : null,
                'place'          => collect([$trainee?->city?->translated('name'), $trainee?->region?->translated('name')])->filter()->implode(' — ') ?: null,
            ];
        }

        return $row;
    }

    private function description(GymRequest $request): string
    {
        $item = $request->requestable;

        return match (true) {
            $item instanceof Booking && $item->isTrial() => __('Trial visit'),
            $item instanceof Booking       => $item->gymOffer?->title ?? (string) ($item->gymService?->displayName() ?: $request->details),
            $item instanceof GymMembership => __('Membership request'),
            default                        => (string) $request->details,
        };
    }

    /**
     * Block a trainee from this gym: no new bookings or membership requests; their waiting
     * bookings here are cancelled and their booking / membership rows removed.
     *
     * @return string the message to show
     */
    public function block(Gym $gym, User $by, int $traineeId): string
    {
        $trainee = User::whereKey($traineeId)->first();
        if (! $trainee || ! $trainee->isTrainee()) {
            throw BusinessException::notFound(__('Trainee not found.'));
        }

        DB::transaction(function () use ($gym, $by, $trainee) {
            GymBlock::firstOrCreate(['gym_id' => $gym->id, 'trainee_id' => $trainee->id], ['blocked_by' => $by->id]);

            $bookings = Booking::where('gym_id', $gym->id)->where('trainee_id', $trainee->id)
                ->where('status', BookingStatusEnum::BOOKED)->lockForUpdate()->get();
            foreach ($bookings as $booking) {
                $this->bookings->release($booking);
                // a neutral "the gym cancelled your booking" — never "you were blocked"
                Notifier::users($trainee, 'booking_cancelled', [
                    'gym'     => Notifier::name($gym),
                    'service' => BookingService::serviceName($booking),
                    'day'     => Notifier::day($booking->booking_date),
                    'reason'  => Notifier::reason(null),
                ], ['subject' => $booking, 'data' => ['booking_id' => $booking->id]]);
            }

            GymMembership::where('gym_id', $gym->id)->where('trainee_id', $trainee->id)->where('status', GymMembership::PENDING)
                ->update(['status' => GymMembership::REJECTED, 'handled_at' => now()]);

            GymRequest::pending()->where('gym_id', $gym->id)->where('trainee_id', $trainee->id)
                ->whereIn('type', [GymRequestTypeEnum::BOOKING, GymRequestTypeEnum::MEMBERSHIP])
                ->delete();
        });

        return __(':name was blocked 🚫', ['name' => $trainee->name]);
    }

    /**
     * OwnerBooking[]: today's bookings at the gym, every status, newest first.
     */
    public function todaysBookings(Gym $gym, ?int $branchId): array
    {
        return Booking::with(['trainee', 'gymService.service', 'gymOffer', 'payments'])
            ->where('gym_id', $gym->id)
            ->whereDate('booking_date', GymFacts::today())
            ->when($branchId, fn ($q, $v) => $q->where(fn ($b) => $b->where('branch_id', $v)->orWhereNull('branch_id')))
            ->latest('id')
            ->get()
            ->map(fn (Booking $b) => [
                'id'           => $b->id,
                'trainee_name' => (string) $b->trainee?->name,
                'service_name' => $b->isTrial() ? __('Trial visit') : ($b->gymOffer?->title ?? (string) $b->gymService?->displayName()),
                'kind'         => $b->isTrial() ? 'trial' : ($b->subscription_sale_id ? 'resale' : ($b->subscription_id ? 'plan' : 'visit')),
                'window'       => $b->tier?->value,
                'window_from'  => F::time($b->window_starts_at),
                'window_to'    => F::time($b->window_ends_at),
                'amount'       => F::money($b->payments->sortByDesc('id')->first()?->amount_received ?? $b->price),
                'status'       => $b->status === BookingStatusEnum::EXPIRED ? BookingStatusEnum::CANCELLED->value : $b->status->value,
            ])->values()->all();
    }

    /**
     * PendingRequestDetails: the row plus `freeze` / `resale`.
     */
    public function details(GymRequest $request): array
    {
        $item = $request->requestable;

        return $this->row($request) + [
            'freeze' => $item instanceof SubscriptionFreeze ? $this->freezeDetails($item) : null,
            'resale' => $item instanceof SubscriptionSale ? $this->resaleDetails($item) : null,
        ];
    }

    /**
     * An `unfreeze` request: the fee to collect, its split, and the plan's end date once confirmed
     * now (frozen days not used yet come back off it).
     */
    private function freezeDetails(SubscriptionFreeze $freeze): array
    {
        $sub   = $freeze->subscription;
        $fee   = (int) round((float) $freeze->fee);
        $admin = $this->freezes->adminShare($fee);
        $rate  = $this->freezes->adminShareRate();
        $early = $freeze->status === FreezeStatusEnum::ACTIVE && $freeze->ends_at->isFuture();
        $unused = $early ? max(0, $freeze->days - (int) ceil($freeze->starts_at->diffInHours(now()) / 24)) : 0;

        return [
            'plan_summary'     => $sub->type->label() . ' · ' . $sub->tier->label(),
            'frozen_until'     => F::timestamp($freeze->ends_at),
            'ends_early'       => $early,
            'unused_days'      => $unused,
            'check_in_days'    => \App\Services\Api\SubscriptionService::checkInDays($sub),
            'days'             => (int) $freeze->days,
            'starts_at'        => F::timestamp($freeze->starts_at),
            'new_end_date'     => F::date($sub->ends_at?->copy()->subDays($unused)),
            'fee'              => $fee,
            'gym_share'        => $fee - $admin,
            'admin_share'      => $admin,
            'gym_share_rate'   => round(1 - $rate, 4),
            'admin_share_rate' => round($rate, 4),
        ];
    }

    private function resaleDetails(SubscriptionSale $sale): array
    {
        $sale->loadMissing(['buyer', 'seller', 'subscription']);
        $price     = (float) $sale->agreed_price;
        $buyerPays = (int) round($price + (float) $sale->buyer_fee);
        $sellerGets = (int) round($price - (float) $sale->seller_fee);
        $step      = $this->sales->currentStep($sale);
        $booking   = $sale->isBookingStyle();

        return [
            // booking: confirmed with the buyer's code like a booking; steps: a sale on the old handover
            'flow'             => $booking ? 'booking' : 'steps',
            // booking flow: awaiting_cash → awaiting_buyer (approves the amount) → awaiting_seller_payout
            'stage'            => ! $booking ? null : match ($sale->status) {
                SubscriptionSaleStatusEnum::RESERVED => 'awaiting_cash',
                SubscriptionSaleStatusEnum::PAID     => 'awaiting_buyer',
                default                              => 'awaiting_seller_payout',
            },
            'price'            => (int) round($price),
            'buyer_fee'        => (int) round((float) $sale->buyer_fee),
            'seller_fee'       => (int) round((float) $sale->seller_fee),
            'gym_share'        => (int) round((float) $sale->buyer_fee + (float) $sale->seller_fee),
            'platform_fee'     => (int) round((float) $sale->platform_fee),
            'platform_rate'    => round((float) $sale->platform_fee_rate / 100, 4),
            'buyer_name'       => (string) $sale->buyer?->name,
            'seller_name'      => (string) $sale->seller?->name,
            'plan_summary'     => $sale->subscription->type->label() . ' · ' . $sale->subscription->tier->label(),
            'days_left'        => $sale->subscription->remainingDays(),
            'check_in_days'    => \App\Services\Api\SubscriptionService::checkInDays($sale->subscription),
            'current_step'     => $step,
            'step_dates'       => array_map(fn ($d) => F::timestamp($d), $this->sales->stepDates($sale)),
            'buyer_confirmed'  => $sale->gym_confirmed_at !== null,
            'seller_confirmed' => $sale->transferred_at !== null,
            'buyer_pays'       => $buyerPays,
            'seller_gets'      => $sellerGets,
            'buyer_fee_rate'   => round((float) $sale->buyer_fee_rate / 100, 4),
            'seller_fee_rate'  => round((float) $sale->seller_fee_rate / 100, 4),
            'fees'             => $buyerPays - $sellerGets,
            // GODGY's cut from the package: the platform fee (the buyer fee on the old steps)
            'admin_share'      => (int) round((float) ($booking ? $sale->platform_fee : $sale->buyer_fee)),
        ];
    }

    /**
     * A booking-style sale: with the buyer's code, reception takes the cash (the platform fee leaves
     * the package); once the buyer approved and the plan moved, confirming says the seller was paid.
     */
    private function confirmResale(SubscriptionSale $sale, GymRequest $request, User $user, ?string $code): string
    {
        if (! $sale->isBookingStyle()) {
            throw BusinessException::field('type', __('A sale needs no approval — walk it through its handover steps.'));
        }

        return match ($sale->status) {
            SubscriptionSaleStatusEnum::RESERVED => $this->confirmBooking($sale->booking, $request, $user, $code),
            SubscriptionSaleStatusEnum::PAID     => throw new BusinessException(__('Waiting for the buyer to approve the amount.')),
            default => __('EGP :amount handed to the seller — waiting for them to confirm.', ['amount' => $this->payouts->markPaid($sale, $user)]),
        };
    }

    private function confirmUnfreeze(SubscriptionFreeze $freeze, User $user): string
    {
        $result = $this->freezes->confirmUnfreeze($freeze, $user);

        return __('EGP :fee received — EGP :share taken from your package.', ['fee' => $result['fee'], 'share' => $result['admin_share']]);
    }

    /**
     * A waiting booking confirmed with the code the trainee shows (digits, with or without "GD-").
     * Same effect as reception's confirm: cash_confirmed, commission debited, trainee approves the amount.
     */
    private function confirmBooking(Booking $booking, GymRequest $request, User $user, ?string $code): string
    {
        if (! $user->canInGym($request->gym, StaffPermissionEnum::CONFIRM_ENTRY_CASH->value)) {
            throw BusinessException::forbidden(__("You don't have permission for this."));
        }

        $typed = self::bareCode($code);
        if ($typed === '') {
            throw BusinessException::field('code', __("Type the trainee's code first."));
        }
        if (! in_array($booking->status, [BookingStatusEnum::BOOKED, BookingStatusEnum::CHECKED_IN], true)) {
            throw new BusinessException(__('This request was already handled.'));
        }
        if (! hash_equals(self::bareCode($booking->code), $typed)) {
            throw BusinessException::field('code', __('Wrong code ❌ check it with the trainee.'));
        }

        $amount = (int) round((float) $booking->price);
        $this->reception->confirm($user, $request->gym, $booking, $amount, [], $request->branch_id);

        return $booking->isTrial()
            ? __('Trial visit confirmed — enjoy the workout.')
            : __('Code confirmed — EGP :amount received ✓', ['amount' => $amount]);
    }

    /**
     * "4827", "GD-482731" → "482731", "tr-8akyb" → "8AKYB": what the Orders tab compares.
     */
    private static function bareCode(?string $code): string
    {
        $code = strtoupper(trim((string) $code));
        $code = preg_replace('/^(GD|TR)-/', '', $code);

        return preg_replace('/[^A-Z0-9]+/', '', $code);
    }

    /**
     * A trainee joins the gym; no money moves.
     */
    private function confirmMembership(GymMembership $membership, User $user): string
    {
        DB::transaction(function () use ($membership, $user) {
            $membership = GymMembership::whereKey($membership->id)->lockForUpdate()->first();
            if ($membership->status !== GymMembership::PENDING) {
                throw new BusinessException(__('This request was already handled.'));
            }
            $membership->update(['status' => GymMembership::ACTIVE, 'handled_at' => now()]);
            $this->requests->close($membership, GymRequestStatusEnum::CONFIRMED, $user);
        });

        Notifier::users($membership->trainee, 'membership_accepted', ['gym' => Notifier::name($membership->gym)],
            ['subject' => $membership, 'gym' => $membership->gym]);

        return __(':name is now a member ✓', ['name' => $membership->trainee?->name]);
    }

    /**
     * Renewal cash received: commission is debited and the new period starts when the running one ends.
     */
    private function confirmRenewal(Subscription $renewal, User $user): string
    {
        return DB::transaction(function () use ($renewal, $user) {
            $renewal = Subscription::with(['gym', 'plan.service', 'trainee'])->whereKey($renewal->id)->lockForUpdate()->first();
            if ($renewal->status !== SubscriptionStatusEnum::PENDING_PAYMENT) {
                throw new BusinessException(__('This request was already handled.'));
            }

            $amount = (int) round((float) $renewal->price * $this->commission->rateFor($renewal) / 100);
            $this->wallet->deductCommission($renewal->gym, $amount, $renewal,
                __('Plan commission — :name', ['name' => $renewal->trainee?->name]), WalletTransactionTypeEnum::SUBSCRIPTION, true);
            $this->payments->activateSubscription($renewal);
            $this->requests->close($renewal, GymRequestStatusEnum::CONFIRMED, $user);

            Notifier::users($renewal->trainee, 'plan_activated', [
                'plan'  => Notifier::label('enums.' . $renewal->type->value),
                'gym'   => Notifier::name($renewal->gym),
                'from'  => Notifier::day($renewal->starts_at),
                'until' => Notifier::date($renewal->ends_at),
            ], ['subject' => $renewal, 'data' => ['subscription_id' => $renewal->id]]);

            return __('Confirmed — EGP :amount commission taken from your package.', ['amount' => $amount]);
        });
    }
}
