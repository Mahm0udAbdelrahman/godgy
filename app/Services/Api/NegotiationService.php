<?php

namespace App\Services\Api;

use App\Enums\NegotiationStatusEnum;
use App\Enums\SubscriptionSaleStatusEnum;
use App\Exceptions\BusinessException;
use App\Models\Gym;
use App\Models\GymService;
use App\Models\NegotiationOffer;
use App\Models\SubscriptionSale;
use App\Models\User;
use App\Services\GymRules;
use App\Services\SettingService;
use App\Services\SubscriptionSaleService;
use App\Support\GymFacts;
use Illuminate\Support\Facades\DB;

/**
 * Trainee price offers (contract §4.7, §4.10).
 *  - services: `negotiation_attempts` per trainee per gym per day (gym time zone). An offer
 *    >= the hidden minimum is accepted and booked at that price for this trainee only.
 *  - resale listings: 3 offers per buyer per listing; accepted (>= the server threshold)
 *    reserves the listing for the buyer.
 * A declined offer is a 200 answer, not an error.
 */
class NegotiationService
{
    public function __construct(
        private GymRules $rules,
        private SettingService $settings,
        private BookingService $bookings,
    ) {}

    public function maxAttempts(): int
    {
        return (int) $this->settings->get('negotiation_max_attempts');
    }

    /**
     * @return array{result: string, attempts_left: int, booking: ?\App\Models\Booking, message: string}
     */
    public function offerOnService(User $trainee, array $data): array
    {
        return DB::transaction(function () use ($trainee, $data) {
            $service = GymService::with(['gym', 'service', 'priceTiers'])->whereKey($data['service_id'])->lockForUpdate()->first();
            if (! $service || $service->gym_id !== (int) $data['gym_id'] || ! $service->isAvailable()) {
                throw BusinessException::notFound(__('Service not found.'));
            }
            $this->rules->assertAcceptsTrainees($service->gym);
            $this->rules->assertNotBlocked($service->gym, $trainee);

            if (! GymFacts::serviceNegotiable($service)) {
                throw new BusinessException(__("This service doesn't take offers."));
            }

            $date = $this->bookings->purchaseDate($service, $data['date'] ?? null)->toDateString();
            if (! $service->tier($data['window'])) {
                throw BusinessException::field('window', __('This window is not sold for this service.'));
            }

            $listed = (int) round($service->finalPrice($data['window']));
            $amount = (int) $data['offered_price'];
            if ($amount < 1 || $amount > $listed) {
                throw BusinessException::field('offered_price', __('Offer between EGP 1 and EGP :price.', ['price' => $listed]));
            }

            $used = $this->usedToday($trainee, $service->gym);
            if ($used >= $this->maxAttempts()) {
                throw new BusinessException(__("You've used your :n attempts at this gym.", ['n' => $this->maxAttempts()]));
            }

            $accepted = $amount >= (float) $service->min_accepted_price;
            $offer = NegotiationOffer::create([
                'trainee_id'      => $trainee->id,
                'gym_id'          => $service->gym_id,
                'negotiable_type' => $service->getMorphClass(),
                'negotiable_id'   => $service->id,
                'tier'            => $data['window'],
                'date'            => $date,
                'amount'          => $amount,
                'status'          => $accepted ? NegotiationStatusEnum::ACCEPTED : NegotiationStatusEnum::REJECTED,
            ]);

            $booking = $accepted
                ? $this->bookings->create($trainee, [
                    'gym_id' => $service->gym_id, 'service_id' => $service->id, 'date' => $date, 'window' => $data['window'],
                ], (float) $amount, $offer)
                : null;

            return [
                'result'        => $accepted ? 'accepted' : 'declined',
                'attempts_left' => max(0, $this->maxAttempts() - $used - 1),
                'booking'       => $booking,
                'message'       => $accepted
                    ? __('Accepted! Booked for you only at EGP :price.', ['price' => $amount])
                    : __('The gym declined EGP :price. Try a higher offer.', ['price' => $amount]),
            ];
        });
    }

    /**
     * NegotiationStatus: {attempts_left, attempts_max} for this trainee at this gym today.
     */
    public function status(User $trainee, Gym $gym): array
    {
        return [
            'attempts_left' => max(0, $this->maxAttempts() - $this->usedToday($trainee, $gym)),
            'attempts_max'  => $this->maxAttempts(),
        ];
    }

    private function usedToday(User $trainee, Gym $gym): int
    {
        return NegotiationOffer::where('trainee_id', $trainee->id)->where('gym_id', $gym->id)
            ->where('negotiable_type', 'gym_service')
            ->whereDate('date', GymFacts::today())
            ->count();
    }

    /**
     * @return array{result: string, attempts_left: int, message: string}
     */
    public function offerOnListing(User $buyer, SubscriptionSale $sale, int $amount): array
    {
        return DB::transaction(function () use ($buyer, $sale, $amount) {
            $sale = SubscriptionSale::with('gym')->whereKey($sale->id)->lockForUpdate()->first();

            if ($sale->status !== SubscriptionSaleStatusEnum::LISTED) {
                throw BusinessException::notFound(__('Listing not found.'));
            }
            if ($sale->seller_id === $buyer->id) {
                throw new BusinessException(__("You can't buy your own plan."));
            }
            $this->rules->assertFeature($sale->gym, 'sale');

            $price = (int) round((float) $sale->app_price);
            if ($amount < 1 || $amount > $price) {
                throw BusinessException::field('offered_price', __('Offer between EGP 1 and EGP :price.', ['price' => $price]));
            }

            $max  = 3;
            $used = NegotiationOffer::where('trainee_id', $buyer->id)
                ->where('negotiable_type', $sale->getMorphClass())->where('negotiable_id', $sale->id)->count();
            if ($used >= $max) {
                throw new BusinessException(__("You've used your :n offers on this plan.", ['n' => $max]));
            }

            $accepted = $amount >= (float) $sale->min_accepted_price;
            $offer = NegotiationOffer::create([
                'trainee_id'      => $buyer->id,
                'gym_id'          => $sale->gym_id,
                'negotiable_type' => $sale->getMorphClass(),
                'negotiable_id'   => $sale->id,
                'amount'          => $amount,
                'status'          => $accepted ? NegotiationStatusEnum::ACCEPTED : NegotiationStatusEnum::REJECTED,
            ]);

            $booking = $accepted ? app(SubscriptionSaleService::class)->reserve($sale, $buyer, $amount, $offer) : null;

            return [
                'result'        => $accepted ? 'accepted' : 'declined',
                'attempts_left' => max(0, $max - $used - 1),
                // accepted: go to the gym and pay — the activation pass (also in Bookings)
                'purchase'      => $booking ? \App\Http\Resources\V1\ListingResource::purchase($sale->fresh(['gym.region', 'booking'])) : null,
                'message'       => $accepted
                    ? __('The seller accepted EGP :price. Go to the gym and pay EGP :total to take the plan.', ['price' => $amount, 'total' => (int) round((float) $booking->price)])
                    : __('The seller declined EGP :price.', ['price' => $amount]),
            ];
        });
    }
}
