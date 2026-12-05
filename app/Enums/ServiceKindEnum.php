<?php

namespace App\Enums;

enum ServiceKindEnum: string
{
    case DAY_PASS = 'day_pass';
    case MONTHLY = 'monthly';
    case QUARTERLY = 'quarterly';
    case ADD_ON = 'add_on';
    case PERSONAL_TRAINER = 'personal_trainer';

    /**
     * Monthly / quarterly services are subscriptions: booking one creates a subscription.
     */
    public function isSubscription(): bool
    {
        return in_array($this, [self::MONTHLY, self::QUARTERLY], true);
    }

    public function defaultDurationDays(): int
    {
        return match ($this) {
            self::MONTHLY   => 30,
            self::QUARTERLY => 90,
            default         => 1,
        };
    }

    public static function subscriptionValues(): array
    {
        return [self::MONTHLY->value, self::QUARTERLY->value];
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
