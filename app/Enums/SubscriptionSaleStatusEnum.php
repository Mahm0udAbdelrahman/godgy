<?php

namespace App\Enums;

enum SubscriptionSaleStatusEnum: string
{
    case LISTED = 'listed';
    case RESERVED = 'reserved';
    case PAID = 'paid';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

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
