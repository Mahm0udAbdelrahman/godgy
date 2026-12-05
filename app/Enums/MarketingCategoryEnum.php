<?php

namespace App\Enums;

enum MarketingCategoryEnum: string
{
    case SUPPLEMENTS = 'supplements';
    case EQUIPMENT = 'equipment';
    case PT_PACKAGES = 'pt_packages';
    case OTHER = 'other';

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
