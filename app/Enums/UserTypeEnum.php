<?php

namespace App\Enums;

enum UserTypeEnum: string
{
    case TRAINEE = 'trainee';
    case GYM = 'owner';
    case STAFF = 'staff';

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
