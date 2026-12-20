<?php

namespace App\Services\Gym;

use App\Enums\BookingStatusEnum;
use App\Enums\CashPaymentStatusEnum;
use App\Enums\ServiceKindEnum;
use App\Enums\SubscriptionSaleStatusEnum;
use App\Exceptions\BusinessException;
use App\Models\Booking;
use App\Models\CashPayment;
use App\Models\CheckIn;
use App\Models\Gym;
use App\Models\GymService;
use App\Models\Rating;
use App\Models\ResaleTrial;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\CashPaymentService;
use App\Services\CodeGenerator;
use App\Services\CommissionService;
use App\Services\WalletService;
use App\Support\ApiFormat as F;
use App\Support\GymFacts;
use Illuminate\Support\Facades\DB;

/**
 * Reception (contract §7.7, §8.4, §9.1):
 *  - check: a read (retried like a GET) — never changes anything; unusable codes answer 200 with is_valid=false
 *  - confirm: booked -> cash_confirmed, commission taken now; a repeat answers the same confirmation
 *  - operation: polled until the trainee approves or disputes the amount
 *  - rating: the gym's private rating of the trainee (saving again replaces it)
 */
class ReceptionService
{
    public const TRAINEE_TAGS = ['cares_for_equipment', 'respectful', 'punctual', 'pays_quickly'];

    public function __construct(
        private CashPaymentService $payments,
        private CommissionService $commission,
        private WalletService $wallet,
    ) {}

    /**
     * The booking a QR or typed code names. Codes are 4 digits, unique among a gym's open
     * bookings only, so this gym's open booking wins; older codes ("GD-482731", "TR-8AKYB") still
     * work with or without their prefix.
     */
    public function findBooking(?string $code, ?string $qr, ?Gym $gym = null): ?Booking
    {
        if ($qr) {
            $id = CodeGenerator::parseQr($qr, 'booking');
            if ($id) {
                return Booking::find($id);
            }
            // a trial pass's own QR (the market card) opens its free booking
            if ($trial = CodeGenerator::parseQr($qr, 'trial')) {
                return ResaleTrial::find($trial)?->booking;
            }
            $code = $qr;   // the trainee app falls back to the plain code
        }

        $code = strtoupper(trim((string) $code));
        $bare = preg_replace('/^(GD|TR)-/', '', $code);
        if ($bare === '') {
            return null;
        }

        return Booking::whereIn('code', array_values(array_unique([$code, $bare, 'GD-' . $bare, 'TR-' . $bare])))
            ->when($gym, fn ($q) => $q->orderByRaw('CASE WHEN gym_id = ? THEN 0 ELSE 1 END', [$gym->id]))
            ->orderByRaw("CASE WHEN status IN ('booked', 'checked_in') THEN 0 ELSE 1 END")
            ->latest('id')
            ->first();
    }

    /**
     * Why this booking can't be confirmed at this gym today, or null.
     */
    public function invalidReason(Booking $booking, Gym $gym): ?string
    {
        $booking->loadMissing('gym');

        return match (true) {
            $booking->gym_id !== $gym->id => __('This booking is for :gym.', ['gym' => $booking->gym?->translated('name')]),
            // a trial visit lasts while its plan is on the market
            $booking->isTrial() && $booking->status === BookingStatusEnum::BOOKED
                && ! in_array($booking->trial?->sale?->status, [SubscriptionSaleStatusEnum::LISTED, SubscriptionSaleStatusEnum::RESERVED], true)
                => __('This plan is no longer on the market.'),
            in_array($booking->status, [BookingStatusEnum::CANCELLED, BookingStatusEnum::EXPIRED], true) => __('This booking was cancelled.'),
            in_array($booking->status, [BookingStatusEnum::CASH_CONFIRMED, BookingStatusEnum::COMPLETED, BookingStatusEnum::DISPUTED], true)
                => __('Already used — entry confirmed at :time.', ['time' => $booking->cash_confirmed_at?->copy()->setTimezone(GymFacts::tz())->format('H:i') ?? '—']),
            // the date only, never the time of day; a plan bought earlier starts on any later day
            $booking->subscription_id === null && $booking->subscription_sale_id === null && ! $booking->isTrial() && $booking->booking_date->toDateString() !== GymFacts::today()
                => __('This booking is for :date, not today.', ['date' => $booking->booking_date->toDateString()]),
            ($booking->subscription_id !== null || $booking->subscription_sale_id !== null || $booking->isTrial()) && $booking->booking_date->toDateString() > GymFacts::today()
                => __('This booking is for :date, not today.', ['date' => $booking->booking_date->toDateString()]),
            default => null,
        };
    }

    /**
     * EntryCheck for a code / QR at this gym.
     */
    public function check(Gym $gym, ?string $code, ?string $qr): array
    {
        $booking = $this->findBooking($code, $qr, $gym);
        if (! $booking) {
            return $this->invalid($gym, strtoupper(trim((string) ($code ?? $qr))), __('No booking with this code.'));
        }

        $booking->loadMissing(['gym', 'trainee', 'gymService.service', 'gymOffer', 'sale.seller', 'trial.sale.seller']);
        $reason  = $this->invalidReason($booking, $gym);
        $valid   = $reason === null;
        $price   = (int) round((float) $booking->price);
        $isTrial = $booking->isTrial();
        $due     = $valid ? $price : 0;
        [$rate, $commission] = $this->commission->forBooking($booking, $due);
        $commission = $valid ? $commission : 0;
        $sale    = $booking->sale;
        $trainee = $booking->trainee;

        return [
            'booking_id'      => $booking->id,
            'code'            => $booking->code,
            'trainee_id'      => $trainee?->id,
            'trainee_name'    => (string) $trainee?->name,
            'trainee_since'   => F::date($trainee?->created_at),
            'trainee_visits'  => $trainee ? CheckIn::where('trainee_id', $trainee->id)->count() : 0,
            'trainee_rating'  => $this->traineeRating($trainee),
            // days the trainee checked in on their running plan at this gym (null: no plan here)
            'plan_check_in_days' => $this->planCheckInDays($trainee, $gym),
            'service_name'    => $isTrial
                ? __('Trial visit — :seller\'s plan', ['seller' => (string) $booking->trial?->sale?->seller?->name])
                : ($booking->gymOffer?->title ?? (string) $booking->gymService?->displayName()),
            'date'            => F::date($booking->booking_date),
            'window'          => $booking->tier?->value,
            'window_from'     => F::time($booking->window_starts_at),
            'window_to'       => F::time($booking->window_ends_at),
            // `resale`: the buyer takes over [resale.seller_name]'s plan once they approve the amount
            'kind'            => $isTrial ? 'trial' : ($sale ? 'resale' : ($booking->subscription_id ? 'plan' : 'visit')),
            // a trial visit: free — nothing to collect, no commission, nothing to approve
            'trial_id'        => $booking->resale_trial_id,
            'resale'          => $sale ? [
                'listing_id'   => $sale->id,
                'seller_name'  => (string) $sale->seller?->name,
                'price'        => (int) round((float) $sale->agreed_price),
                'buyer_fee'    => (int) round((float) $sale->buyer_fee),
                'seller_gets'  => (int) round($sale->sellerNet()),
                'gym_share'    => (int) round((float) $sale->buyer_fee + (float) $sale->seller_fee),
                'platform_fee' => (int) round((float) $sale->platform_fee),
            ] : null,
            'price_type'      => match (true) {
                (bool) $booking->gym_offer_id         => 'offer',
                (bool) $booking->negotiation_offer_id => 'negotiated',
                default                               => 'regular',
            },
            'service_price'   => $price,
            'add_ons'         => $valid && ! $sale && ! $isTrial ? $this->addOns($booking) : [],
            'is_valid'        => $valid,
            'invalid_reason'  => $reason,
            'cash_to_collect' => $due,
            'commission_rate' => round($rate / 100, 4),
            'commission'      => $commission,
            'balance_after'   => (int) round((float) $this->wallet->walletOf($gym->owner)->balance - $commission),
        ];
    }

    private function planCheckInDays(?User $trainee, Gym $gym): ?int
    {
        if (! $trainee) {
            return null;
        }
        $plan = \App\Models\Subscription::where('trainee_id', $trainee->id)->where('gym_id', $gym->id)
            ->where('status', \App\Enums\SubscriptionStatusEnum::ACTIVE)->where('ends_at', '>', now())
            ->latest('id')->first();

        return $plan ? \App\Services\Api\SubscriptionService::checkInDays($plan) : null;
    }

    /**
     * Extras reception can add to the visit: the gym's active add-on services, priced at the booking's window.
     */
    public function addOns(Booking $booking): array
    {
        return GymService::with(['service', 'priceTiers'])->where('gym_id', $booking->gym_id)->available()
            ->where('kind', ServiceKindEnum::ADD_ON)
            ->whereKeyNot($booking->gym_service_id ?? 0)
            ->get()
            ->map(fn (GymService $s) => [
                'id'       => $s->id,
                'name'     => $s->displayName(),
                'detail'   => $booking->tier ? $booking->tier->label() . ($s->description ? ' • ' . $s->description : '') : $s->description,
                'price'    => (int) round((float) ($booking->tier ? $s->finalPrice($booking->tier) : null) ?: (float) $s->priceTiers->min('price')),
                'selected' => false,
            ])->values()->all();
    }

    /**
     * @param int[]|null $addOnIds
     */
    public function confirm(User $staff, Gym $gym, Booking $booking, int $amountReceived, ?array $addOnIds, ?int $branchId): array
    {
        if ($booking->isTrial()) {
            return $this->confirmTrial($staff, $gym, $booking, $branchId);
        }

        // A repeat of a confirmation that already went through answers the same confirmation
        if (in_array($booking->status, [BookingStatusEnum::CASH_CONFIRMED, BookingStatusEnum::COMPLETED, BookingStatusEnum::DISPUTED], true)
            && $booking->gym_id === $gym->id && ($payment = $this->payments->latestFor($booking))) {
            return $this->confirmation($payment);
        }

        if ($reason = $this->invalidReason($booking, $gym)) {
            throw new BusinessException($reason);
        }

        $available = collect($this->addOns($booking))->keyBy('id');
        $addOnIds  = array_values(array_unique(array_map('intval', $addOnIds ?? [])));
        foreach ($addOnIds as $id) {
            if (! $available->has($id)) {
                throw BusinessException::field('add_on_ids', __("One of the extra services isn't on this booking."));
            }
        }

        $due = (int) round((float) $booking->price) + (int) $available->only($addOnIds)->sum('price');
        if ($amountReceived <= 0 || $amountReceived !== $due) {
            throw BusinessException::field('amount_received', __('The cash received must be EGP :amount.', ['amount' => $due]));
        }

        $booking->loadMissing(['gymService.service', 'gymOffer']);
        $summary = collect([$booking->gymOffer?->title ?? $booking->gymService?->displayName()])
            ->merge($available->only($addOnIds)->pluck('name'))->filter()->implode(' + ');

        $payment = DB::transaction(fn () => $this->payments->confirmCash($booking, $staff, $amountReceived, $addOnIds, $summary, $branchId));

        return $this->confirmation($payment);
    }

    /**
     * Lets a trial visit in: no cash, no commission, nothing for the trainee to approve — the
     * booking is done at once and the trial pass used. A repeat answers the same confirmation.
     */
    private function confirmTrial(User $staff, Gym $gym, Booking $booking, ?int $branchId): array
    {
        $booking = DB::transaction(function () use ($staff, $gym, $booking, $branchId) {
            $booking = Booking::with(['gym', 'trainee', 'trial.sale'])->whereKey($booking->id)->lockForUpdate()->first();
            if ($booking->status === BookingStatusEnum::COMPLETED && $booking->gym_id === $gym->id) {
                return $booking;
            }
            if ($reason = $this->invalidReason($booking, $gym)) {
                throw new BusinessException($reason);
            }

            $now = now();
            $booking->update([
                'status'            => BookingStatusEnum::COMPLETED,
                'checked_in_at'     => $booking->checked_in_at ?? $now,
                'cash_confirmed_at' => $now,
                'branch_id'         => $branchId ?? $booking->branch_id,
            ]);
            $booking->trial?->update(['used_at' => $now]);
            if (! CheckIn::where('booking_id', $booking->id)->exists()) {
                CheckIn::create([
                    'gym_id'        => $booking->gym_id,
                    'branch_id'     => $branchId ?? $booking->branch_id,
                    'trainee_id'    => $booking->trainee_id,
                    'booking_id'    => $booking->id,
                    'checked_in_by' => $staff->id,
                    'method'        => 'code',
                ]);
            }
            app(\App\Services\GymRequestService::class)->close($booking, \App\Enums\GymRequestStatusEnum::CONFIRMED, $staff);

            return $booking;
        });

        return $this->trialConfirmation($booking);
    }

    private function trialConfirmation(Booking $booking): array
    {
        $booking->loadMissing(['trainee', 'gym.owner']);
        $at = F::timestamp($booking->cash_confirmed_at);

        return [
            'booking_id'    => $booking->id,
            'trial_id'      => $booking->resale_trial_id,
            'reference'     => (string) $booking->code,
            'status'        => 'approved',
            'trainee_name'  => (string) $booking->trainee?->name,
            'summary'       => __('Trial visit'),
            'cash_received' => 0,
            'commission'    => 0,
            'balance_after' => (int) round((float) $this->wallet->walletOf($booking->gym->owner)->balance),
            'confirmed_at'  => $at,
            'approved_at'   => $at,
        ];
    }

    /**
     * EntryConfirmation of the booking's operation at this gym.
     */
    public function operation(Gym $gym, Booking $booking): array
    {
        if ($booking->isTrial() && $booking->gym_id === $gym->id && $booking->status === BookingStatusEnum::COMPLETED) {
            return $this->trialConfirmation($booking);
        }
        $payment = $booking->gym_id === $gym->id ? $this->payments->latestFor($booking) : null;
        if (! $payment) {
            throw BusinessException::notFound(__('Operation not found.'));
        }

        return $this->confirmation($payment);
    }

    public function confirmation(CashPayment $payment): array
    {
        $payment->loadMissing(['trainee', 'payable']);
        $ledger = WalletTransaction::where('reference_type', $payment->getMorphClass())->where('reference_id', $payment->id)->oldest('id')->first();

        return [
            'booking_id'    => $payment->payable_id,
            'reference'     => (string) $payment->reference,
            'status'        => match ($payment->status) {
                CashPaymentStatusEnum::CONFIRMED => 'approved',
                CashPaymentStatusEnum::REJECTED  => 'disputed',
                default                          => 'pending',
            },
            'trainee_name'  => (string) $payment->trainee?->name,
            'summary'       => (string) $payment->summary,
            'cash_received' => F::money($payment->amount_received ?? $payment->amount),
            'commission'    => F::money($payment->commission_amount),
            'balance_after' => F::money($ledger?->balance_after ?? $this->wallet->walletOf($payment->gym->owner)->balance),
            'confirmed_at'  => F::timestamp($payment->created_at),
            'approved_at'   => $payment->status === CashPaymentStatusEnum::CONFIRMED ? F::timestamp($payment->trainee_responded_at) : null,
        ];
    }

    /**
     * TraineeRating: the gym's private rating of the trainee for this visit (saving again replaces it).
     */
    public function rate(User $staff, Gym $gym, Booking $booking, array $data): array
    {
        if ($booking->gym_id !== $gym->id) {
            throw BusinessException::notFound(__('Booking not found.'));
        }
        if (! in_array($booking->status, [BookingStatusEnum::CASH_CONFIRMED, BookingStatusEnum::COMPLETED], true)) {
            throw new BusinessException(__('You can rate a trainee after confirming their entry.'));
        }

        $checkIn = CheckIn::where('booking_id', $booking->id)->firstOrFail();
        $rating  = Rating::updateOrCreate(
            ['check_in_id' => $checkIn->id, 'target' => 'trainee'],
            [
                'booking_id' => $booking->id,
                'gym_id'     => $gym->id,
                'trainee_id' => $booking->trainee_id,
                'rater_id'   => $staff->id,
                'stars'      => (int) $data['stars'],
                'tags'       => array_values(array_intersect($data['tags'] ?? [], self::TRAINEE_TAGS)),
                'comment'    => $data['notes'] ?? null,
            ]
        );

        return [
            'id'         => $rating->id,
            'booking_id' => $booking->id,
            'trainee_id' => $booking->trainee_id,
            'stars'      => (int) $rating->stars,
            'tags'       => array_values($rating->tags ?? []),
            'notes'      => $rating->comment,
        ];
    }

    public function traineeRating(?User $trainee): ?float
    {
        if (! $trainee) {
            return null;
        }
        $avg = Rating::where('trainee_id', $trainee->id)->where('target', 'trainee')->avg('stars');

        return $avg !== null ? round((float) $avg, 1) : null;
    }

    private function invalid(Gym $gym, string $code, string $reason): array
    {
        return [
            'booking_id' => 0, 'code' => $code, 'trainee_id' => null, 'trainee_name' => '', 'trainee_since' => null,
            'trainee_visits' => 0, 'trainee_rating' => null, 'service_name' => '', 'date' => null, 'window' => null,
            'window_from' => null, 'window_to' => null, 'price_type' => 'regular', 'service_price' => 0, 'add_ons' => [],
            'is_valid' => false, 'invalid_reason' => $reason, 'cash_to_collect' => 0, 'commission_rate' => 0.0,
            'commission' => 0, 'balance_after' => (int) round((float) $this->wallet->walletOf($gym->owner)->balance),
        ];
    }
}
