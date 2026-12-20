<?php

namespace App\Enums;

/**
 * The booking windows a service is priced in. Every service has the three timed windows
 * (peak, mid, off-peak); subscriptions also have `any_time`, always the most expensive.
 */
enum PriceTierEnum: string
{
    case PEAK = 'peak';
    case MID = 'mid';
    case OFF = 'off_peak';
    case ANY_TIME = 'any_time';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * The windows a service of this kind is priced in: four for a subscription, three otherwise.
     *
     * @return string[]
     */
    public static function valuesFor(ServiceKindEnum $kind): array
    {
        return $kind->isSubscription()
            ? self::values()
            : [self::PEAK->value, self::MID->value, self::OFF->value];
    }

    /**
     * Translated label for API responses and the dashboard.
     */
    public function label(): string
    {
        return __('enums.' . $this->value);
    }
}
