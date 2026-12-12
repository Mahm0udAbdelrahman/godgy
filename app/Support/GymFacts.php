<?php

namespace App\Support;

use App\Enums\PriceTierEnum;
use App\Models\Gym;
use App\Models\GymService;
use App\Models\PriceTier;
use App\Services\GymRules;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Derived gym / service figures shared by the trainee and owner resources.
 */
class GymFacts
{
    public static function tz(): string
    {
        return config('app.business_timezone', 'Africa/Cairo');
    }

    /** Now in the gyms' time zone. */
    public static function now(): Carbon
    {
        return now(self::tz());
    }

    /** Today's date (YYYY-MM-DD) in the gyms' time zone. */
    public static function today(): string
    {
        return self::now()->toDateString();
    }

    public static function isOpenNow(Gym $gym): bool
    {
        if (! $gym->is_open) {
            return false;
        }
        if (! $gym->opens_at || ! $gym->closes_at || $gym->opens_at === $gym->closes_at) {
            return true;
        }

        $now = self::now()->format('H:i:s');

        return $gym->opens_at < $gym->closes_at
            ? $now >= $gym->opens_at && $now < $gym->closes_at
            : $now >= $gym->opens_at || $now < $gym->closes_at;   // open past midnight
    }

    /**
     * Lowest price of the gym's bookable non-plan services ("from EGP 80").
     */
    public static function fromPrice(Gym $gym): int
    {
        if (isset($gym->min_price)) {
            return (int) round((float) $gym->min_price);
        }

        $services = $gym->relationLoaded('services') ? $gym->services : $gym->services()->available()->with('priceTiers')->get();
        $prices   = $services->reject->isSubscription()->flatMap(fn (GymService $s) => $s->priceTiers->pluck('price'));
        if ($prices->isEmpty()) {
            $prices = $services->flatMap(fn (GymService $s) => $s->priceTiers->pluck('price'));
        }

        return (int) round((float) ($prices->min() ?? 0));
    }

    public static function serviceNegotiable(GymService $service): bool
    {
        return $service->negotiation_enabled
            && $service->min_accepted_price !== null
            && $service->gym && app(GymRules::class)->featureEnabled($service->gym, 'negotiation');
    }

    /** "The day pass accepts offers": any bookable non-plan service is negotiable. */
    public static function isNegotiable(Gym $gym): bool
    {
        if (! app(GymRules::class)->featureEnabled($gym, 'negotiation')) {
            return false;
        }
        $services = $gym->relationLoaded('services') ? $gym->services : $gym->services()->available()->get();

        return $services->contains(fn (GymService $s) => ! $s->isSubscription() && $s->negotiation_enabled && $s->min_accepted_price !== null);
    }

    /**
     * WindowPrice[] in peak, mid, off_peak order; spots_left only when given.
     */
    public static function windows(GymService $service, ?int $spotsLeft = null, bool $withSpots = false): array
    {
        return $service->priceTiers
            ->sortBy(fn (PriceTier $t) => array_search($t->tier, PriceTierEnum::cases(), true))
            ->map(function (PriceTier $t) use ($service, $spotsLeft, $withSpots) {
                $w = [
                    'window' => $t->tier->value,
                    'from'   => ApiFormat::time($t->starts_at),
                    'to'     => ApiFormat::time($t->ends_at),
                    'price'  => ApiFormat::money($service->finalPrice($t->tier)),
                ];
                if ($withSpots) {
                    $w['spots_left'] = $spotsLeft;
                }

                return $w;
            })->values()->all();
    }

    /**
     * A bundle's original price: each service at its mid-window price, else its cheapest.
     */
    /**
     * A service's regular price: its cheapest window ("starts from").
     */
    public static function regularPrice(GymService $service): int
    {
        return (int) round((float) ($service->priceTiers->min('price') ?? 0));
    }

    /**
     * What an offer is compared to: the regular price of its one service (since 2026-12-05),
     * or the bundle sum of an older multi-service offer.
     */
    public static function offerRegularPrice(Collection $services): int
    {
        return $services->count() === 1 ? self::regularPrice($services->first()) : self::bundleSum($services);
    }

    public static function bundleSum(Collection $services): int
    {
        return (int) round($services->sum(fn (GymService $s) => (float) ($s->tier(PriceTierEnum::MID)?->price ?? $s->priceTiers->min('price') ?? 0)));
    }
}
