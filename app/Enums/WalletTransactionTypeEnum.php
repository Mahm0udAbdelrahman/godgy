<?php

namespace App\Enums;

enum WalletTransactionTypeEnum: string
{
    case TOPUP = 'top_up';
    case ENTRY = 'entry';                // commission on a confirmed day-pass entry
    case SERVICE = 'service';            // commission on another service (class, sauna, trainer)
    case SUBSCRIPTION = 'subscription';  // commission on a new / renewed plan
    case FREEZE = 'freeze';              // GODGY's share of a freeze fee
    case SALE = 'sale';                  // GODGY's share of a resale's fees
    case COMMISSION = 'commission';      // any other commission
    case OFFER_FEE = 'offer_fee';
    case MARKETING_FEE = 'ad_fee';
    case REFUND = 'refund';
    case SIGNUP_CREDIT = 'signup_credit';  // free starting credit for a new owner (admin setting)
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
        return __('enums.' . $this->value);
    }
}
