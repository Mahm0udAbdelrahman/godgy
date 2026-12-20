<?php

namespace App\Enums;

/**
 * The two sections of the admin service catalog. A gym only offers catalog rows; a row of the
 * subscription section becomes a monthly or quarterly plan, a row of the visit section keeps
 * its own (non-subscription) kind.
 */
enum ServiceCategoryEnum: string
{
    case SUBSCRIPTION = 'subscription';
    case VISIT = 'visit';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function forKind(ServiceKindEnum $kind): self
    {
        return $kind->isSubscription() ? self::SUBSCRIPTION : self::VISIT;
    }

    /**
     * The service kinds a catalog row of this section may be.
     *
     * @return string[]
     */
    public function kinds(): array
    {
        return match ($this) {
            self::SUBSCRIPTION => ServiceKindEnum::subscriptionValues(),
            self::VISIT        => array_values(array_diff(ServiceKindEnum::values(), ServiceKindEnum::subscriptionValues())),
        };
    }

    public function label(): string
    {
        return __('enums.category_' . $this->value);
    }
}
