<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Admin controlled settings with typed defaults. Values are cached and the
 * cache is flushed whenever the admin saves settings.
 */
class SettingService
{
    private const CACHE_KEY = 'app_settings';

    /**
     * key => [default, type, group]
     * Commission rates live on the service catalog (one rate per service, monthly and quarterly included).
     */
    public const DEFAULTS = [
        // authentication
        'otp_enabled'                 => [false, 'bool', 'auth'],
        // wallet
        'low_balance_threshold'       => [100, 'decimal', 'wallet'],
        'low_balance_repeat_hours'    => [24, 'int', 'wallet'],
        'vodafone_cash_number'        => ['', 'string', 'wallet'],
        'admin_transfer_name'         => ['GODGY for Sports Services', 'string', 'wallet'],
        'instapay_address'            => ['', 'string', 'wallet'],
        // freeze: fee = (price / days) * freeze_fee_rate% * freeze days; platform takes freeze_platform_share%
        'freeze_fee_rate'             => [30, 'decimal', 'freeze'],
        'freeze_platform_share'       => [30, 'decimal', 'freeze'],
        'freeze_packages'             => ['3,7,10', 'string', 'freeze'],
        // subscription resale fees (percent of the sale price) and the auto-accept threshold of buyer offers
        'sale_seller_fee_rate'        => [3, 'decimal', 'sale'],
        'sale_buyer_fee_rate'         => [5, 'decimal', 'sale'],
        'resale_min_accept_percent'   => [90, 'decimal', 'sale'],
        // negotiation
        'negotiation_max_attempts'    => [3, 'int', 'negotiation'],
        // admin feature switches (apply to all gyms, on top of each gym switch)
        'feature_freeze_enabled'      => [true, 'bool', 'features'],
        'feature_negotiation_enabled' => [true, 'bool', 'features'],
        'feature_sale_enabled'        => [true, 'bool', 'features'],
        'feature_offers_enabled'      => [true, 'bool', 'features'],
        // offers & marketing
        'offer_publishing_fee'        => [30, 'decimal', 'marketing'],
        'marketing_paid'              => [false, 'bool', 'marketing'],
        'marketing_fee'               => [0, 'decimal', 'marketing'],
    ];

    public function all(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, fn () => Setting::pluck('value', 'key')->all());

        $values = [];
        foreach (self::DEFAULTS as $key => [$default, $type]) {
            $values[$key] = $this->cast(array_key_exists($key, $stored) ? $stored[$key] : $default, $type);
        }

        return $values;
    }

    public function get(string $key, mixed $fallback = null): mixed
    {
        return $this->all()[$key] ?? $fallback;
    }

    public function set(array $values): void
    {
        foreach ($values as $key => $value) {
            if (! isset(self::DEFAULTS[$key])) {
                continue;
            }
            [, $type, $group] = self::DEFAULTS[$key];
            Setting::updateOrCreate(['key' => $key], [
                'value' => $type === 'bool' ? ($value ? '1' : '0') : (string) $value,
                'type'  => $type,
                'group' => $group,
            ]);
        }

        Cache::forget(self::CACHE_KEY);
    }

    public function freezePackages(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', $this->get('freeze_packages')))));
    }

    /**
     * Marketing ad price (0 when marketing is free).
     */
    public function adFee(): float
    {
        return $this->get('marketing_paid') ? (float) $this->get('marketing_fee') : 0.0;
    }

    private function cast(mixed $value, string $type): mixed
    {
        return match ($type) {
            'bool'    => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'int'     => (int) $value,
            'decimal' => (float) $value,
            default   => (string) $value,
        };
    }
}
