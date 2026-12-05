<?php

namespace App\Services\Gym;

use App\Enums\BookingStatusEnum;
use App\Enums\FreezeStatusEnum;
use App\Enums\GymRequestStatusEnum;
use App\Enums\GymRequestTypeEnum;
use App\Enums\StaffPermissionEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Exceptions\BusinessException;
use App\Models\Booking;
use App\Models\GymRequest;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\SubscriptionSale;
use App\Models\User;
use App\Services\Api\FreezeService;
use App\Services\CashPaymentService;
use App\Services\CommissionService;
use App\Services\GymRequestService;
use App\Services\Notifier;
use App\Services\SubscriptionSaleService;
use App\Services\WalletService;
use App\Support\ApiFormat as F;
use Illuminate\Support\Facades\DB;

/**
 * Owner "pending requests" (contract §7.6, §8.3, §9.2–§9.4): freezes and plan renewals wait for
 * the gym to collect the cash; resales are walked through their handover steps (advance).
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
    ) {}

    public function list(User $user, int $gymId, ?int $branchId, ?string $type, int $perPage)
    {
        return GymRequest::with(['trainee', 'requestable'])->pending()
            ->where('gym_id', $gymId)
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
    public function confirm(GymRequest $request, User $user): string
    {
        $item = $request->requestable;

        return match ($request->type) {
            GymRequestTypeEnum::RESALE => throw BusinessException::field('type', __('A sale needs no approval — walk it through its handover steps.')),
            GymRequestTypeEnum::FREEZE => $this->confirmFreeze($item, $user),
            default                    => $item instanceof Booking
                ? $this->confirmBooking($item, $request, $user)
                : $this->confirmRenewal($item, $user),
        };
    }

    public function reject(GymRequest $request, User $user, ?string $reason): void
    {
        $item = $request->requestable;

        DB::transaction(function () use ($request, $item, $user, $reason) {
            $request = GymRequest::whereKey($request->id)->lockForUpdate()->first();
            if (! $request || $request->status !== GymRequestStatusEnum::PENDING) {
                throw new BusinessException(__('This request was already handled.'));
            }

            if ($item instanceof Booking) {
                $item->update(['status' => BookingStatusEnum::CANCELLED, 'cancelled_at' => now()]);
                $item->subscription?->update(['status' => SubscriptionStatusEnum::CANCELLED]);
            } elseif ($item instanceof Subscription) {
                $item->update(['status' => SubscriptionStatusEnum::CANCELLED]);
            } elseif ($item instanceof SubscriptionFreeze) {
                $item->update(['status' => FreezeStatusEnum::CANCELLED]);
            } elseif ($item instanceof SubscriptionSale) {
                $this->sales->gymReject($item);
            }

            $this->requests->close($item, GymRequestStatusEnum::REJECTED, $user, $reason);
        });

        Notifier::send($request->trainee, 'request_rejected', ['reason' => (string) $reason], ['gym_request_id' => $request->id]);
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
        return [
            'id'           => $request->id,
            'type'         => $request->type->value,
            'trainee_name' => (string) $request->trainee?->name,
            'description'  => (string) $request->details,
            'amount'       => F::money($request->amount),
            'created_at'   => F::timestamp($request->created_at),
        ];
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

    private function freezeDetails(SubscriptionFreeze $freeze): array
    {
        $sub   = $freeze->subscription;
        $fee   = (int) round((float) $freeze->fee);
        $admin = $this->freezes->adminShare($fee);
        $rate  = $this->freezes->adminShareRate();

        return [
            'plan_summary'     => $sub->type->label() . ' · ' . $sub->tier->label(),
            'days'             => (int) $freeze->days,
            'starts_at'        => F::timestamp($freeze->starts_at),
            'new_end_date'     => F::date($sub->ends_at?->copy()->addDays($freeze->days)),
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

        return [
            'buyer_name'       => (string) $sale->buyer?->name,
            'seller_name'      => (string) $sale->seller?->name,
            'plan_summary'     => $sale->subscription->type->label() . ' · ' . $sale->subscription->tier->label(),
            'days_left'        => $sale->subscription->remainingDays(),
            'current_step'     => $step,
            'step_dates'       => array_map(fn ($d) => F::timestamp($d), $this->sales->stepDates($sale)),
            'buyer_confirmed'  => $sale->gym_confirmed_at !== null,
            'seller_confirmed' => $sale->transferred_at !== null,
            'buyer_pays'       => $buyerPays,
            'seller_gets'      => $sellerGets,
            'buyer_fee_rate'   => round((float) $sale->buyer_fee_rate / 100, 4),
            'seller_fee_rate'  => round((float) $sale->seller_fee_rate / 100, 4),
            'fees'             => $buyerPays - $sellerGets,
            'admin_share'      => (int) round((float) $sale->buyer_fee),
        ];
    }

    private function confirmFreeze(SubscriptionFreeze $freeze, User $user): string
    {
        $result = $this->freezes->activate($freeze, $user);

        return __('EGP :fee received — EGP :share taken from your package.', ['fee' => $result['fee'], 'share' => $result['admin_share']]);
    }

    /**
     * Legacy booking-type request (opened by an older reception flow): confirms the booked price in cash.
     */
    private function confirmBooking(Booking $booking, GymRequest $request, User $user): string
    {
        $payment = $this->payments->confirmCash($booking, $user, (float) $request->amount);

        return __('Confirmed — EGP :amount commission taken from your package.', ['amount' => (int) round((float) $payment->commission_amount)]);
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

            Notifier::send($renewal->trainee, 'subscription_confirmed', [], ['subscription_id' => $renewal->id]);

            return __('Confirmed — EGP :amount commission taken from your package.', ['amount' => $amount]);
        });
    }
}
