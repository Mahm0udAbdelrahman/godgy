<?php

namespace App\Enums;

enum StaffPermissionEnum: string
{
    case CONFIRM_ENTRY_CASH = 'confirm_entry_cash';        // reception: confirm entry and cash received
    case CONFIRM_FREEZE_RESALE = 'confirm_freeze_resale';  // pending requests (freezes, resales, plans)
    case EDIT_PRICES_TIMES = 'edit_prices_times';          // services, prices, windows, negotiation
    case TOP_UP_PACKAGE = 'top_up_package';                // top-ups and the ledger
    case SWITCHES_ADS = 'switches_ads';                    // gym switches, open/close, offers, marketing ads

    /**
     * Keeps only the known wire values (unknown strings are dropped silently).
     */
    public static function filter(array $values): array
    {
        return array_values(array_unique(array_intersect($values, self::values())));
    }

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
