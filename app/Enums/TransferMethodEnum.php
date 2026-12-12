<?php

namespace App\Enums;

enum TransferMethodEnum: string
{
    case VODAFONE_CASH = 'vodafone_cash';
    case INSTAPAY = 'insta_pay';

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
