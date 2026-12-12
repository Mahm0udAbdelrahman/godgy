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
     * Translated label for API responses (worded for the trainee).
     */
    public function label(): string
    {
        return __('enums.' . $this->value);
    }

    /**
     * Label for the admin dashboard, worded for someone watching every booking.
     */
    public function adminLabel(): string
    {
        return match ($this) {
            self::BOOKED         => __('Booked'),
            self::CHECKED_IN     => __('Checked in'),
            self::CASH_CONFIRMED => __('Cash awaiting trainee approval'),
            self::COMPLETED      => __('Completed'),
            self::CANCELLED      => __('Cancelled'),
            self::DISPUTED       => __('Disputed'),
            self::EXPIRED        => __('Expired'),
        };
    }

    /**
     * Statuses where the trainee came to the gym, so the price counts as earned.
     */
    public static function attended(): array
    {
        return [self::CHECKED_IN, self::CASH_CONFIRMED, self::COMPLETED];
    }
}
