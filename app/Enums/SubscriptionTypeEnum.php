<?php

namespace App\Enums;

enum SubscriptionTypeEnum: string
{
    case MONTHLY = 'monthly';
    case QUARTERLY = 'quarterly';

    public function durationDays(): int
    {
        return match ($this) {
            self::MONTHLY   => 30,
            self::QUARTERLY => 90,
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Translated label for API responses and the dashboard.
     */
    public function label(): string
    {
        return __('enums.' . $this->value);
    }
}
