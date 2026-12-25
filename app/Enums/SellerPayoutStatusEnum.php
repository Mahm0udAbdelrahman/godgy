<?php

namespace App\Enums;

/**
 * Where the seller's money of a resold plan stands (sales activated like a booking only).
 */
enum SellerPayoutStatusEnum: string
{
    /** The plan moved; the gym hasn't handed the money over yet. */
    case TO_PAY = 'to_pay';

    /** The gym says it paid; the seller hasn't answered. Never confirmed for them. */
    case AWAITING_SELLER = 'awaiting_seller';

    /** The seller says they didn't get it (the gym said it paid, or it never did): with the admin. */
    case DISPUTED = 'disputed';

    /** The seller confirmed (or the admin settled it as paid): the sale is closed. */
    case RECEIVED = 'received';

    public function label(): string
    {
        return match ($this) {
            self::TO_PAY          => __('Seller not paid yet'),
            self::AWAITING_SELLER => __('Waiting for the seller to confirm'),
            self::DISPUTED        => __("Seller says they didn't get it"),
            self::RECEIVED        => __('Seller confirmed'),
        };
    }

    public static function open(): array
    {
        return [self::TO_PAY, self::AWAITING_SELLER, self::DISPUTED];
    }
}
