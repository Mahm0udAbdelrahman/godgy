<?php

namespace App\Enums;

enum FreezeStatusEnum: string
{
    case PENDING_PAYMENT = 'pending_payment';
    case ACTIVE = 'active';
    /** The frozen days ran out and the gym hasn't confirmed the unfreeze (fee) yet: no entry, no check-in. */
    case AWAITING_UNFREEZE = 'awaiting_unfreeze';
    case COMPLETED = 'completed';
    case ENDED_EARLY = 'ended_early';
    case CANCELLED = 'cancelled';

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
