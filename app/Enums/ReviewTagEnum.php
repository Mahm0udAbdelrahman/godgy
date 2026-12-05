<?php

namespace App\Enums;

enum ReviewTagEnum: string
{
    case CLEANLINESS = 'cleanliness';
    case COACHES = 'coaches';
    case CROWDING = 'crowding';
    case EQUIPMENT = 'equipment';
    case RECEPTION = 'reception';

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
