<?php

namespace App\Enums;

enum BookingStatusEnum: string
{
    case BOOKED = 'booked';
    case CHECKED_IN = 'checked_in';
    case CASH_CONFIRMED = 'cash_confirmed';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
    case DISPUTED = 'disputed';
    case EXPIRED = 'expired';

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
