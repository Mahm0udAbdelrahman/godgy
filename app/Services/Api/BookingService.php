<?php

namespace App\Services\Api;

use App\Enums\BookingStatusEnum;
use App\Enums\GymRequestStatusEnum;
use App\Enums\GymRequestTypeEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Exceptions\BusinessException;
use App\Models\Booking;
use App\Models\GymOffer;
use App\Models\GymService;
use App\Models\NegotiationOffer;
use App\Models\PriceTier;
use App\Models\Subscription;
use App\Models\User;
use App\Services\CodeGenerator;
use App\Services\CommissionService;
use App\Services\GymRequestService;
use App\Services\GymRules;
use App\Services\Notifier;
use App\Support\GymFacts;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Trainee books a service for today or tomorrow (gym time zone) in one of its three price
 * windows and pays cash in the gym. Booking a monthly / quarterly service also creates the
 * plan, activated at the reception's confirmation. Cancelling before entry is free.
 *
 * Capacity model: `daily_capacity` (gym_services.max_attendance) caps one service per day,
 * across its windows; every window of the day shows the same `spots_left`.
 */
class BookingService
{
    /** Statuses that still hold a place. */
    private const HOLDING = [
        BookingStatusEnum::BOOKED, BookingStatusEnum::CHECKED_IN, BookingStatusEnum::CASH_CONFIRMED, BookingStatusEnum::COMPLETED,
    ];

    public function __construct(
        private GymRules $rules,
        private CommissionService $commission,
        private GymRequestService $requests,
    ) {}

    /**
     * upcoming = booked | checked_in | cash_confirmed (date ascending); past = the rest (descending).
     */
    public function list(User $trainee, ?string $scope, int $perPage)
    {
        $active = [BookingStatusEnum::BOOKED, BookingStatusEnum::CHECKED_IN, BookingStatusEnum::CASH_CONFIRMED];

        $query = $trainee->bookings()->with(self::relations());

        if ($scope === 'upcoming') {
            $query->whereIn('status', $active)->orderBy('booking_date')->orderBy('window_starts_at')->orderBy('id');
        } elseif ($scope === 'past') {
            $query->whereNotIn('status', $active)->orderByDesc('booking_date')->orderByDesc('id');
        } else {
            $query->orderByDesc('booking_date')->orderByDesc('id');
        }

        return $query->paginate($perPage);
    }

    public static function relations(): array
    {
        return ['gym', 'gymService.service', 'gymOffer', 'review', 'payments', 'trial'];
    }

    /**
     * Places taken on a service for a day (all windows).
     */
    public function bookedOn(GymService $service, string $date): int
    {
        return Booking::where('gym_service_id', $service->id)
            ->whereDate('booking_date', $date)
            ->whereIn('status', self::HOLDING)
            ->count();
    }

    /**
     * WindowPrice[] of a service for a day, with spots_left (<= 0 = full).
     * A plan is bought on any day and has no per-day capacity: its windows
     * always have room, whatever the date.
     */
    public function availability(GymService $service, ?string $date): array
    {
        if ($service->isSubscription()) {
            return GymFacts::windows($service, 999, true);
        }

        $date  = $this->bookableDate($date)->toDateString();
        $spots = $service->max_attendance ? $service->max_attendance - $this->bookedOn($service, $date) : 999;

        return GymFacts::windows($service, max(0, $spots), true);
    }

    /**
     * @param float|null $negotiatedPrice set only by an accepted negotiation (same transaction)
     */
    public function create(User $trainee, array $data, ?float $negotiatedPrice = null, ?NegotiationOffer $negotiation = null): Booking
    {
        $created = false;

        $booking = DB::transaction(function () use ($trainee, $data, $negotiatedPrice, $negotiation, &$created) {
            $service = GymService::with(['gym', 'service', 'priceTiers'])->whereKey($data['service_id'])->lockForUpdate()->first();
            if (! $service || $service->gym_id !== (int) $data['gym_id'] || ! $service->isAvailable()) {
                throw BusinessException::notFound(__('Service not found.'));
            }

            $gym = $service->gym;
            $this->rules->assertAcceptsTrainees($gym);
            $this->rules->assertNotBlocked($gym, $trainee);

            $plan = $service->isSubscription();
            $date = $this->purchaseDate($service, $data['date'] ?? null);
            $tier = $service->tier($data['window']);
            if (! $tier) {
                throw BusinessException::field('window', __('This window is not sold for this service.'));
            }

            // Visits only: a plan's window is a daily slot for the whole plan, not today's
            $now = GymFacts::now();
            if (! $plan && $date->isSameDay($now) && $tier->starts_at <= $tier->ends_at && $tier->ends_at <= $now->format('H:i:s')) {
                throw BusinessException::field('window', __('This window has already ended today — book it for tomorrow.'));
            }

            // A quick manual double-submit returns the booking already made
            $existing = Booking::where('trainee_id', $trainee->id)->where('gym_service_id', $service->id)
                ->whereDate('booking_date', $date)->where('status', BookingStatusEnum::BOOKED)->first();
            if ($existing && $negotiatedPrice === null) {
                if ($existing->tier === $tier->tier) {
                    return $existing;
                }
                throw new BusinessException(__('You already booked this service for that day.'));
            }

            if (! $plan && $service->max_attendance && $this->bookedOn($service, $date->toDateString()) >= $service->max_attendance) {
                throw new BusinessException(__('This window is full — pick another one.'));
            }

            $price = $service->finalPrice($tier->tier);
            $offer = null;
            if (! empty($data['offer_id'])) {
                $offer = GymOffer::running()->where('gym_id', $gym->id)->find($data['offer_id']);
                if (! $offer || ! $offer->services()->whereKey($service->id)->exists()) {
                    throw BusinessException::field('offer_id', __('This offer is no longer available.'));
                }
                $price = (float) $offer->price;
            }
            if ($negotiatedPrice !== null) {
                $price = $negotiatedPrice;
            }

            $subscription = $service->isSubscription() ? $this->openSubscription($trainee, $service, $tier, $price) : null;

            $booking = new Booking([
                'code'                 => CodeGenerator::unique('bookings', 'code', 6, 'GD-', digitsOnly: true),   // digits only: the Orders tab types just the digits
                'trainee_id'           => $trainee->id,
                'gym_id'               => $gym->id,
                'branch_id'            => $data['branch_id'] ?? $gym->mainBranch?->id,
                'gym_service_id'       => $service->id,
                'gym_offer_id'         => $offer?->id,
                'negotiation_offer_id' => $negotiation?->id,
                'subscription_id'      => $subscription?->id,
                'booking_date'         => $date->toDateString(),
                'tier'                 => $tier->tier,
                'window_starts_at'     => $tier->starts_at,
                'window_ends_at'       => $tier->ends_at,
                'price'                => $price,
                'status'               => BookingStatusEnum::BOOKED,
            ]);

            $this->rules->assertCanCoverCommission($gym, $this->commission->amount($price, $this->commission->rateFor($booking->setRelation('gymService', $service))));
            $booking->save();
            $negotiation?->update(['used_at' => now()]);

            // The Orders tab's "new bookings": confirmed there with the trainee's code, or at reception
            $this->requests->open(GymRequestTypeEnum::BOOKING, $gym, $trainee, $booking, $price,
                $service->displayName(), $booking->branch_id);
            $created = true;

            return $booking;
        });

        if ($created) {
            $this->notifyCreated($trainee, $booking->load(self::relations()), $negotiatedPrice !== null);
        }

        return $booking->load(self::relations());
    }

    /**
     * Free cancellation any time before entering the gym (nothing was paid in advance).
     */
    public function cancel(User $trainee, Booking $booking): Booking
    {
        $this->assertOwner($trainee, $booking);

        DB::transaction(function () use ($booking) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->first();
            if ($booking->status !== BookingStatusEnum::BOOKED) {
                throw new BusinessException(__("You can't cancel after you've checked in."));
            }

            $this->release($booking);
            $this->requests->close($booking, GymRequestStatusEnum::REJECTED);
            // a resale's activation: the listing goes back to the market
            if ($booking->subscription_sale_id) {
                app(\App\Services\SubscriptionSaleService::class)->buyerCancelled($booking);
            }
        });

        Notifier::gym($booking->gym, 'booking_cancelled_by_trainee', [
            'trainee' => $trainee->name,
            'service' => self::serviceName($booking),
            'window'  => Notifier::label('enums.' . $booking->tier?->value),
            'day'     => Notifier::day($booking->booking_date),
        ], ['subject' => $booking, 'branch_id' => $booking->branch_id, 'data' => ['booking_id' => $booking->id]]);

        return $booking->fresh(self::relations());
    }

    /**
     * The gym hears about a new booking; the trainee keeps a receipt in the bell
     * (a negotiated one says the offer was accepted).
     */
    private function notifyCreated(User $trainee, Booking $booking, bool $negotiated): void
    {
        $price  = (int) round((float) $booking->price);
        $params = [
            'trainee' => $trainee->name,
            'gym'     => Notifier::name($booking->gym),
            'service' => self::serviceName($booking),
            'window'  => Notifier::label('enums.' . $booking->tier?->value),
            'from'    => substr((string) $booking->window_starts_at, 0, 5),
            'to'      => substr((string) $booking->window_ends_at, 0, 5),
            'day'     => Notifier::day($booking->booking_date),
            'amount'  => $price,
            'code'    => $booking->code,
        ];
        $opts = ['subject' => $booking, 'data' => ['booking_id' => $booking->id, 'amount' => $price]];

        Notifier::gym($booking->gym, $negotiated ? 'booking_new_negotiated' : 'booking_new', $params, $opts + ['branch_id' => $booking->branch_id]);
        Notifier::users($trainee, $negotiated ? 'negotiation' : 'booking_confirmed', $params, $opts);
    }

    public static function serviceName(Booking $booking): string
    {
        $booking->loadMissing('gymOffer', 'gymService.service');

        return (string) ($booking->gymOffer?->title ?? $booking->gymService?->displayName());
    }

    /**
     * Cancels a `booked` booking and frees what it held (plan, negotiated price). Caller holds the row lock.
     */
    public function release(Booking $booking): void
    {
        $booking->update(['status' => BookingStatusEnum::CANCELLED, 'cancelled_at' => now()]);
        $booking->subscription?->update(['status' => SubscriptionStatusEnum::CANCELLED]);

        if ($booking->negotiation_offer_id) {
            NegotiationOffer::whereKey($booking->negotiation_offer_id)->update(['used_at' => null]);
        }
    }

    /**
     * Another trainee's booking is reported as not found.
     */
    public function assertOwner(User $trainee, Booking $booking): void
    {
        if ($booking->trainee_id !== $trainee->id) {
            throw BusinessException::notFound(__('Booking not found.'));
        }
    }

    /**
     * The booking's date: a plan is bought on any day, so it is the day of
     * purchase (any `date` sent is ignored) and reception starts it on any
     * later day; a visit is for today or tomorrow.
     */
    public function purchaseDate(GymService $service, ?string $date): Carbon
    {
        return $service->isSubscription() ? GymFacts::now()->startOfDay() : $this->bookableDate($date);
    }

    /**
     * Today or tomorrow in the gyms' time zone, else 422 on `date`.
     */
    public function bookableDate(?string $date): Carbon
    {
        if ($date === null || $date === '') {
            throw BusinessException::field('date', __('Pick today or tomorrow.'));
        }

        $day   = Carbon::parse($date, GymFacts::tz())->startOfDay();
        $today = GymFacts::now()->startOfDay();

        if (! $day->isSameDay($today) && ! $day->isSameDay($today->copy()->addDay())) {
            throw BusinessException::field('date', __('You can book for today or tomorrow only.'));
        }

        return $day;
    }

    private function openSubscription(User $trainee, GymService $service, PriceTier $tier, float $price): Subscription
    {
        $hasOpen = Subscription::where('trainee_id', $trainee->id)->where('gym_id', $service->gym_id)
            ->where(fn ($q) => $q->where('status', SubscriptionStatusEnum::PENDING_PAYMENT)
                ->orWhere(fn ($q) => $q->where('status', SubscriptionStatusEnum::ACTIVE)->where('ends_at', '>', now())))
            ->exists();
        if ($hasOpen) {
            throw new BusinessException(__('You already have a plan at this gym.'));
        }

        return Subscription::create([
            'trainee_id'           => $trainee->id,
            'gym_id'               => $service->gym_id,
            'subscription_plan_id' => $service->id,
            'type'                 => $service->kind->value,
            'duration_days'        => $service->duration_days,
            'tier'                 => $tier->tier,
            'window_starts_at'     => $tier->starts_at,
            'window_ends_at'       => $tier->ends_at,
            'price'                => $price,
            'status'               => SubscriptionStatusEnum::PENDING_PAYMENT,
        ]);
    }
}
