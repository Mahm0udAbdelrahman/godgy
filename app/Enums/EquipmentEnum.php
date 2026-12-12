<?php

namespace App\Enums;

enum EquipmentEnum: string
{
    case CARDIO = 'cardio';
    case FREE_WEIGHTS = 'free_weights';
    case RESISTANCE = 'resistance';
    case CROSS_FIT = 'cross_fit';
    case SAUNA = 'sauna';
    case STEAM = 'steam';
    case POOL = 'pool';
    case JACUZZI = 'jacuzzi';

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
