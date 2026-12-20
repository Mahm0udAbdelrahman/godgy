<?php

namespace App\Enums;

enum PlatformTransactionTypeEnum: string
{
    case COMMISSION = 'commission';
    case FREEZE = 'freeze';
    case SALE = 'sale';
    case OFFER_FEE = 'offer_fee';
    case MARKETING_FEE = 'ad_fee';
    case ACCOUNT_DELETION = 'account_deletion';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Translated label for API responses and the dashboard.
     */
    public function label(): string
    {
        return match ($this) {
            // revenue lines: the fees, not the operation
            self::FREEZE => __('Freeze fees'),
            self::SALE   => __('Resale fees'),
            default      => __('enums.' . $this->value),
        };
    }
}
