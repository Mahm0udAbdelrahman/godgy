<?php

namespace App\Services;

use App\Enums\BookingStatusEnum;
use App\Enums\CashPaymentStatusEnum;
use App\Enums\GymRequestStatusEnum;
use App\Enums\ServiceKindEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Exceptions\BusinessException;
use App\Models\Booking;
use App\Models\CashPayment;
use App\Models\CheckIn;
use App\Models\PlatformTransaction;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cash paid inside the gym for a booking (contract §9.1):
 *  1. reception confirms the cash      -> booking "cash_confirmed", operation "pending";
 *     the commission (round(cash × rate)) is taken from the owner's package now
 *  2. the trainee approves the amount  -> booking "completed", operation "approved" (closes it)
 *     or disputes it                   -> booking "disputed", operation "disputed", commission refunded
 *  3. the admin settles a dispute       -> "completed" with the amount really paid (commission taken on it),
 *     or "cancelled" when nothing was paid
 */
class CashPaymentService
{
    public function __construct(
        private CommissionService $commission,
        private WalletService $wallet,
        private GymRequestService $requests,
    ) {}

    /**
     * @param int[] $addOnIds gym services added at the reception (their prices are in $amountReceived)
     */
    public function confirmCash(Booking $booking, User $receivedBy, float $amountReceived, array $addOnIds = [], ?string $summary = null, ?int $branchId = null): CashPayment
    {
        return DB::transaction(function () use ($booking, $receivedBy, $amountReceived, $addOnIds, $summary, $branchId) {
            $booking = Booking::with(['gym', 'trainee', 'gymService.service', 'gymOffer', 'sale'])->whereKey($booking->id)->lockForUpdate()->first();

            if (! in_array($booking->status, [BookingStatusEnum::BOOKED, BookingStatusEnum::CHECKED_IN], true)) {
                throw new BusinessException(__('This entry was already confirmed.'));
            }

            // a resale's activation takes the sale's platform fee, not a rate on the buyer's total
            [$rate, $commission] = $this->commission->forBooking($booking, $amountReceived);

            $payment = CashPayment::create([
                'gym_id'            => $booking->gym_id,
                'trainee_id'        => $booking->trainee_id,
                'payable_type'      => $booking->getMorphClass(),
                'payable_id'        => $booking->id,
                'amount'            => $amountReceived,
                'amount_received'   => $amountReceived,
                'commission_rate'   => $rate,
                'commission_amount' => $commission,
                'status'            => CashPaymentStatusEnum::PENDING,
                'received_by'       => $receivedBy->id,
                'reference'         => CodeGenerator::unique('cash_payments', 'reference', 5, 'TX-'),
                'add_on_ids'        => array_values($addOnIds),
                'summary'           => $summary,
            ]);

            $now = now();
            $booking->update([
                'status'            => BookingStatusEnum::CASH_CONFIRMED,
                'checked_in_at'     => $booking->checked_in_at ?? $now,
                'cash_confirmed_at' => $now,
                'branch_id'         => $branchId ?? $booking->branch_id,
            ]);

            if (! CheckIn::where('booking_id', $booking->id)->exists()) {
                CheckIn::create([
                    'gym_id'          => $booking->gym_id,
                    'branch_id'       => $branchId ?? $booking->branch_id,
                    'trainee_id'      => $booking->trainee_id,
                    'booking_id'      => $booking->id,
                    'subscription_id' => $booking->subscription_id,
                    'checked_in_by'   => $receivedBy->id,
                    'method'          => 'code',
                ]);
            }

            // a resale needs the platform fee covered: a low balance blocks the activation (402)
            $this->wallet->deductCommission($booking->gym, $commission, $payment,
                __(':type — :name', ['type' => $this->ledgerType($booking)->label(), 'name' => $booking->trainee?->name]),
                $this->ledgerType($booking), ! $booking->subscription_sale_id);

            if ($booking->subscription_sale_id) {
                app(SubscriptionSaleService::class)->cashConfirmed($booking);
            }

            $this->requests->close($booking, GymRequestStatusEnum::CONFIRMED, $receivedBy);

            Notifier::users($booking->trainee, 'cash_approval', [
                'amount' => (int) round($amountReceived),
                'gym'    => Notifier::name($booking->gym),
            ], ['subject' => $booking, 'data' => ['booking_id' => $booking->id, 'amount' => (int) round($amountReceived)]]);

            return $payment;
        });
    }

    /**
     * Ledger type of a booking's commission: plan, day pass entry, or another service.
     */
    public function ledgerType(Booking $booking): WalletTransactionTypeEnum
    {
        return match (true) {
            (bool) $booking->subscription_sale_id                            => WalletTransactionTypeEnum::SALE,
            (bool) $booking->subscription_id                                 => WalletTransactionTypeEnum::SUBSCRIPTION,
            $booking->gym_offer_id || $booking->gymService?->kind === ServiceKindEnum::DAY_PASS => WalletTransactionTypeEnum::ENTRY,
            default                                                          => WalletTransactionTypeEnum::SERVICE,
        };
    }

    public function pendingFor(Booking $booking): ?CashPayment
    {
        return $booking->payments()->where('status', CashPaymentStatusEnum::PENDING)->latest('id')->first();
    }

    public function latestFor(Booking $booking): ?CashPayment
    {
        return $booking->payments()->latest('id')->first();
    }

    public function approve(Booking $booking, User $trainee): Booking
    {
        $this->assertOwner($booking, $trainee);

        DB::transaction(function () use ($booking) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->first();
            $payment = $this->pendingFor($booking);

            if ($booking->status !== BookingStatusEnum::CASH_CONFIRMED || ! $payment) {
                throw new BusinessException(__('There is no amount waiting for your approval.'));
            }

            $payment->update(['status' => CashPaymentStatusEnum::CONFIRMED, 'trainee_responded_at' => now()]);
            $this->complete($booking);
        });

        $amount = (int) round((float) ($this->latestFor($booking)?->amount_received ?? $booking->price));
        Notifier::gym($booking->gym, 'cash_approved', ['amount' => $amount, 'trainee' => $trainee->name],
            ['subject' => $booking, 'branch_id' => $booking->branch_id, 'data' => ['booking_id' => $booking->id, 'amount' => $amount]]);

        return $booking->fresh(\App\Services\Api\BookingService::relations());
    }

    /**
     * The trainee disputes the amount: the operation is disputed and its commission returned to the package.
     */
    public function dispute(Booking $booking, User $trainee, ?string $reason): Booking
    {
        $this->assertOwner($booking, $trainee);

        DB::transaction(function () use ($booking, $reason) {
            $booking = Booking::with('gym')->whereKey($booking->id)->lockForUpdate()->first();
            if ($booking->status !== BookingStatusEnum::CASH_CONFIRMED) {
                throw new BusinessException(__('Only an amount waiting for your approval can be disputed.'));
            }

            $payment = $this->pendingFor($booking);
            if ($payment) {
                $payment->update(['status' => CashPaymentStatusEnum::REJECTED, 'trainee_responded_at' => now()]);

                if ((float) $payment->commission_amount > 0
                    && PlatformTransaction::where('reference_type', $payment->getMorphClass())->where('reference_id', $payment->id)->exists()) {
                    $this->wallet->credit($booking->gym->owner, (float) $payment->commission_amount, WalletTransactionTypeEnum::REFUND, $payment,
                        __('Commission returned — disputed :ref', ['ref' => $payment->reference]));
                    PlatformTransaction::where('reference_type', $payment->getMorphClass())->where('reference_id', $payment->id)->delete();
                }
            }

            $booking->update(['status' => BookingStatusEnum::DISPUTED, 'disputed_at' => now(), 'dispute_reason' => $reason]);
        });

        $payment = $this->latestFor($booking);
        $amount  = (int) round((float) ($payment?->amount_received ?? $booking->price));
        $opts    = ['subject' => $booking, 'data' => ['booking_id' => $booking->id, 'amount' => $amount]];

        Notifier::gym($booking->gym, 'cash_disputed', [
            'amount'  => $amount,
            'trainee' => $trainee->name,
            'reason'  => Notifier::reason($reason),
        ], $opts + ['branch_id' => $booking->branch_id]);

        Notifier::admins('cash_disputed', [
            'booking'    => $booking->id,
            'gym'        => Notifier::name($booking->gym),
            'amount'     => $amount,
            'commission' => (int) round((float) $payment?->commission_amount),
            'reason'     => Notifier::reason($reason),
        ], $opts);

        return $booking->fresh(\App\Services\Api\BookingService::relations());
    }

    /**
     * The admin settles a disputed amount with what the trainee really paid. More than 0: the visit is
     * completed and what was bought starts, exactly as if the trainee had approved it, and the commission
     * on that amount is taken again (even below a zero balance: the gym has the cash). 0: nothing was
     * paid, so the booking is cancelled and nothing is taken.
     */
    public function settleDispute(Booking $booking, User $admin, int $amount): Booking
    {
        return DB::transaction(function () use ($booking, $admin, $amount) {
            $booking = Booking::with(['gym.owner', 'trainee', 'gymService.service', 'gymOffer', 'sale', 'subscription'])
                ->whereKey($booking->id)->lockForUpdate()->first();
            if ($booking->status !== BookingStatusEnum::DISPUTED) {
                throw new BusinessException(__('This dispute was already settled.'));
            }

            $payment = $this->latestFor($booking);
            // a resale's total is split between the seller, the gym and GODGY: it is paid in full or not at all
            if ($amount > 0 && $booking->sale && $amount !== (int) round($booking->sale->buyerTotal())) {
                throw BusinessException::field('amount', __('A resale is settled with its full total (EGP :amount) or as not paid.',
                    ['amount' => (int) round($booking->sale->buyerTotal())]));
            }
            if ($amount > 0 && ! $payment) {
                throw new BusinessException(__('No cash recorded for this booking yet.'));
            }

            $booking->update(['dispute_settled_amount' => $amount, 'dispute_resolved_at' => now(), 'dispute_resolved_by' => $admin->id]);

            if ($amount > 0) {
                [$rate, $commission] = $this->commission->forBooking($booking, $amount);
                $payment->update(['status' => CashPaymentStatusEnum::CONFIRMED, 'amount_received' => $amount,
                    'commission_rate' => $rate, 'commission_amount' => $commission]);
                $this->wallet->deductCommission($booking->gym, $commission, $payment,
                    __(':type — :name', ['type' => $this->ledgerType($booking)->label(), 'name' => $booking->trainee?->name]),
                    $this->ledgerType($booking), true);
                $this->complete($booking);
            } else {
                app(\App\Services\Api\BookingService::class)->release($booking);
                if ($booking->subscription_sale_id) {
                    app(SubscriptionSaleService::class)->buyerCancelled($booking, unpaid: true);
                }
            }

            $key    = $amount > 0 ? 'dispute_resolved_paid' : 'dispute_resolved_unpaid';
            $params = ['booking' => $booking->id, 'gym' => Notifier::name($booking->gym), 'trainee' => (string) $booking->trainee?->name,
                'amount' => $amount, 'commission' => $amount > 0 ? (int) round((float) $payment->commission_amount) : 0];
            $opts   = ['subject' => $booking, 'data' => ['booking_id' => $booking->id, 'amount' => $amount]];
            Notifier::handled('cash_disputed', $booking, $admin);
            Notifier::users($booking->trainee, $key . '_trainee', $params, $opts);
            Notifier::gym($booking->gym, $key . '_gym', $params, $opts + ['branch_id' => $booking->branch_id]);

            return $booking;
        });
    }

    /** The cash is agreed: the visit is done, a bought plan starts, a resold one moves to the buyer. */
    private function complete(Booking $booking): void
    {
        $booking->update(['status' => BookingStatusEnum::COMPLETED]);

        if ($booking->subscription_id) {
            $this->activateSubscription($booking->subscription);
        }
        if ($booking->subscription_sale_id) {
            app(SubscriptionSaleService::class)->transfer($booking);
        }
    }

    public function activateSubscription(Subscription $subscription): void
    {
        $start = $subscription->requested_start_at && $subscription->requested_start_at->isFuture()
            ? $subscription->requested_start_at
            : now();

        $subscription->update([
            'status'    => SubscriptionStatusEnum::ACTIVE,
            'starts_at' => $start,
            'ends_at'   => $start->copy()->addDays($subscription->duration_days),
        ]);
    }

    private function assertOwner(Booking $booking, User $trainee): void
    {
        if ($booking->trainee_id !== $trainee->id) {
            throw BusinessException::notFound(__('Booking not found.'));
        }
    }
}
