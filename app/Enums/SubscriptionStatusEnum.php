<?php

namespace App\Enums;

enum SubscriptionStatusEnum: string
{
    case PENDING_PAYMENT = 'pending_payment';
    case ACTIVE = 'active';
    case EXPIRED = 'expired';
    case CANCELLED = 'cancelled';
    case SOLD = 'sold';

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
