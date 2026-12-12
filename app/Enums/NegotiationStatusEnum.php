<?php

namespace App\Enums;

enum NegotiationStatusEnum: string
{
    case ACCEPTED = 'accepted';
    case REJECTED = 'declined';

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
