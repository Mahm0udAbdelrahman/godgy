<?php

namespace App\Traits;

use App\Enums\PriceTierEnum;
use App\Models\PriceTier;

/**
 * Time-priced windows: peak / mid / off-peak for every service, plus any time for subscriptions.
 */
trait HasPriceTiers
{
    public function priceTiers()
    {
        return $this->morphMany(PriceTier::class, 'priceable');
    }

    public function tier(PriceTierEnum|string $tier): ?PriceTier
    {
        $tier = $tier instanceof PriceTierEnum ? $tier : PriceTierEnum::from($tier);

        return $this->priceTiers->first(fn (PriceTier $t) => $t->tier === $tier);
    }

    /**
     * Save the given tiers ([{tier, starts_at, ends_at, price}, ...]), keeping ones not sent.
     */
    public function syncPriceTiers(array $tiers): void
    {
        foreach ($tiers as $tier) {
            $this->priceTiers()->updateOrCreate(
                ['tier' => $tier['tier']],
                ['starts_at' => $tier['starts_at'], 'ends_at' => $tier['ends_at'], 'price' => $tier['price']]
            );
        }

        $this->unsetRelation('priceTiers');
    }

    /**
     * Price after the item's discount percent.
     */
    public function finalPrice(PriceTierEnum|string $tier): ?float
    {
        $priceTier = $this->tier($tier);

        if (! $priceTier) {
            return null;
        }

        return round((float) $priceTier->price * (1 - (float) $this->discount_percent / 100), 2);
    }
}
