<?php

/*
|--------------------------------------------------------------------------
| GODGY admin view helpers (from the GODGY Admin Blade template)
|--------------------------------------------------------------------------
| Loaded through composer.json "autoload.files".
|
| NOTE: unlike the template (integer piasters), this project stores money as
| decimal pounds (e.g. 1200.50), so egp() takes pounds.
*/

if (! function_exists('egp')) {
    /**
     * Format an amount in EGP for the current locale.
     * egp(1200) → "EGP 1,200" (en) / "1,200 ج.م" (ar) · egp(52.5) → "EGP 52.50"
     */
    function egp(int|float|string|null $amount, bool $signed = false): string
    {
        $amount = (float) ($amount ?? 0);
        $abs = abs($amount);
        $decimals = fmod($abs, 1.0) === 0.0 ? 0 : 2;
        $number = number_format($abs, $decimals);
        $sign = $amount < 0 ? '− ' : ($signed && $amount > 0 ? '+ ' : '');

        return app()->getLocale() === 'ar'
            ? $sign.$number.' ج.م'
            : $sign.'EGP '.$number;
    }
}

if (! function_exists('bps_to_percent')) {
    /** 1000 bps → "10", 850 → "8.5" (for inputs and labels) */
    function bps_to_percent(int $bps): string
    {
        return rtrim(rtrim(number_format($bps / 100, 2, '.', ''), '0'), '.');
    }
}

if (! function_exists('op_type_label')) {
    /** Human label for an operation / ledger type. */
    function op_type_label(\BackedEnum|string $type): string
    {
        if ($type instanceof \BackedEnum) {
            if (method_exists($type, 'label')) {
                return $type->label();
            }
            $type = (string) $type->value;
        }

        return match ($type) {
            'entry' => __('Day pass'),
            'service_addon' => __('Add-on service'),
            'subscription_monthly' => __('Monthly'),
            'subscription_quarterly' => __('Quarterly'),
            'freeze' => __('Freeze'),
            'resale' => __('Resale'),
            'marketing_fee' => __('Marketing fee'),
            'offer_fee' => __('Offer fee'),
            'topup' => __('Top-up'),
            default => __(ucfirst(str_replace('_', ' ', $type))),
        };
    }
}

if (! function_exists('admin_time')) {
    /** "2:14 PM" for today, "12 Nov" for older dates. Accepts Carbon or string. */
    function admin_time($at): string
    {
        if (! $at) {
            return '—';
        }
        $ts = $at instanceof \DateTimeInterface ? $at->getTimestamp() : strtotime((string) $at);
        $isToday = date('Y-m-d', $ts) === date('Y-m-d');

        return $isToday ? date('g:i A', $ts) : \Illuminate\Support\Carbon::createFromTimestamp($ts)->translatedFormat('j M');
    }
}

if (! function_exists('method_label')) {
    function method_label(\BackedEnum|string|null $method): string
    {
        if ($method instanceof \BackedEnum) {
            if (method_exists($method, 'label')) {
                return $method->label();
            }
            $method = (string) $method->value;
        }

        return match ($method) {
            'vodafone_cash' => __('Vodafone Cash'),
            'insta_pay' => 'InstaPay',
            'instapay' => 'InstaPay',
            default => (string) $method,
        };
    }
}

if (! function_exists('status_tag')) {
    /** g-tag modifier for any status enum/string: ok | warn | danger | '' */
    function status_tag(\BackedEnum|string|null $status): string
    {
        $value = $status instanceof \BackedEnum ? (string) $status->value : (string) $status;

        return match ($value) {
            'approved', 'published', 'active', 'confirmed', 'completed', 'answered', 'checked_in' => 'g-tag--ok',
            'pending', 'pending_payment', 'open', 'listed', 'reserved', 'paid', 'booked', 'cash_confirmed' => 'g-tag--warn',
            'rejected', 'cancelled', 'suspended', 'expired', 'closed', 'disputed' => 'g-tag--danger',
            default => '',
        };
    }
}
