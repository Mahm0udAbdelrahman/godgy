<?php

namespace App\Enums;

enum GymRequestTypeEnum: string
{
    case BOOKING = 'booking';
    case MEMBERSHIP = 'membership';
    case FREEZE = 'freeze';          // legacy: freezes now start at once, without the gym
    case UNFREEZE = 'unfreeze';      // the trainee pays the freeze fee in cash; the gym confirms
    case SUBSCRIPTION = 'subscription';
    case RESALE = 'resale';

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
