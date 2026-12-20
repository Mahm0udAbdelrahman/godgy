<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\GymService;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use Illuminate\Database\Eloquent\Model;

/**
 * Calculates the platform commission (percent) of every confirmed operation.
 * Each catalog service (monthly and quarterly included) has its own rate, set by
 * the admin and applied to all gyms.
 */
class CommissionService
{
    public function __construct(private SettingService $settings) {}

    public function rateFor(Model $payable): float
    {
        return match (true) {
            $payable instanceof Booking            => $this->bookingRate($payable),
            $payable instanceof Subscription       => (float) $payable->plan?->service?->commission_rate,
            $payable instanceof SubscriptionFreeze => (float) $this->settings->get('freeze_platform_share'),
            default                                => 0.0,
        };
    }

    /**
     * What a booking's cash confirmation takes from the package: [rate %, amount]. A resale's
     * activation booking takes the sale's platform fee (price × sale_platform_rate, snapshotted at
     * the reservation), not a rate on the buyer's total.
     *
     * @return array{0: float, 1: int}
     */
    public function forBooking(Booking $booking, float $cash): array
    {
        if ($booking->subscription_sale_id && ($sale = $booking->sale)) {
            return [(float) $sale->platform_fee_rate, (int) round((float) $sale->platform_fee)];
        }
        $rate = $this->rateFor($booking);

        return [$rate, (int) round($cash * $rate / 100)];
    }

    public function amount(float $base, float $rate): float
    {
        return round($base * $rate / 100, 2);
    }

    /**
     * Single service: the service rate. Offer bundle: the rates of its services
     * weighted by each service's cheapest price.
     */
    private function bookingRate(Booking $booking): float
    {
        if (! $booking->gym_offer_id) {
            return (float) $booking->gymService?->service?->commission_rate;
        }

        $services = $booking->gymOffer?->services()->with(['service', 'priceTiers'])->get() ?? collect();
        $weights  = $services->map(fn (GymService $s) => [
            'rate'  => (float) $s->service->commission_rate,
            'price' => (float) ($s->priceTiers->min('price') ?? 0),
        ]);

        $total = $weights->sum('price');
        if ($total <= 0) {
            return (float) ($weights->avg('rate') ?? 0);
        }

        return round($weights->sum(fn ($w) => $w['rate'] * $w['price']) / $total, 2);
    }
}
