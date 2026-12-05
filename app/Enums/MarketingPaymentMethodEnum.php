<?php

namespace App\Enums;

enum MarketingPaymentMethodEnum: string
{
    case FREE = 'free';
    case PACKAGE = 'package';                  // debited from the owner's package balance
    case MANUAL_TRANSFER = 'manual_transfer';  // transferred to the admin, checked off-app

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
