<?php

namespace App\Enums;

enum MarketingAdStatusEnum: string
{
    case PENDING = 'pending';
    case PUBLISHED = 'live';
    case REJECTED = 'rejected';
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
