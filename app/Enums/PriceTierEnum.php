<?php

namespace App\Enums;

enum PriceTierEnum: string
{
    case PEAK = 'peak';
    case MID = 'mid';
    case OFF = 'off_peak';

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
