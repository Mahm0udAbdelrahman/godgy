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
        'owner_signup_credit'         => [500, 'decimal', 'wallet'],   // free package credit for a new gym owner, once (0 = off)
        'low_balance_repeat_hours'    => [24, 'int', 'wallet'],
        'vodafone_cash_number'        => ['', 'string', 'wallet'],
        'admin_transfer_name'         => ['GODGY for Sports Services', 'string', 'wallet'],
        'instapay_address'            => ['', 'string', 'wallet'],
        // freeze: fee = (price / days) * freeze_fee_rate% * freeze days; platform takes freeze_platform_share%
        'freeze_fee_rate'             => [30, 'decimal', 'freeze'],
        'freeze_platform_share'       => [30, 'decimal', 'freeze'],
        'freeze_packages'             => ['3,7,10', 'string', 'freeze'],
        // subscription resale fees (percent of the sale price) and the auto-accept threshold of buyer offers;
        // the gym collects the buyer and seller fees in cash; GODGY's cut (platform rate) comes out of its package
        'sale_seller_fee_rate'        => [3, 'decimal', 'sale'],
        'sale_buyer_fee_rate'         => [5, 'decimal', 'sale'],
        'sale_platform_rate'          => [5, 'decimal', 'sale'],
        'resale_min_accept_percent'   => [90, 'decimal', 'sale'],
        // subscriptions: Renew shows only in the plan's last N days (0 ≤ days left ≤ N)
        'renewal_window_days'         => [3, 'int', 'subscription'],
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
        // fee of today's offers by how many days they run (total per publish); 0 = not set
        'offer_day_rate_1'            => [0, 'decimal', 'marketing'],
        'offer_day_rate_2'            => [0, 'decimal', 'marketing'],
        'offer_day_rate_3'            => [0, 'decimal', 'marketing'],
        // per-day price of a marketing ad by how many days it runs (fee = rate × days); 0 = not set
        'marketing_ad_day_rate_1'     => [0, 'decimal', 'marketing'],
        'marketing_ad_day_rate_2'     => [0, 'decimal', 'marketing'],
        'marketing_ad_day_rate_3'     => [0, 'decimal', 'marketing'],
    ];

    /**
     * Edited on the Commissions page only (freeze, resale and renewal groups), so the generic
     * settings page neither shows nor overwrites them.
     */
    public const COMMISSIONS_PAGE = [
        'freeze_fee_rate', 'freeze_platform_share', 'freeze_packages',
        'sale_buyer_fee_rate', 'sale_seller_fee_rate', 'sale_platform_rate', 'resale_min_accept_percent',
        'renewal_window_days',
    ];

    /** Day counts the offer and ad day rates are set for. */
    public const RATE_DAYS = [1, 2, 3];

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

    /**
     * Today's-offers fee by days: {"1": 25, "2": 45, "3": 60} (only the days that are set).
     *
     * @return array<string, int>
     */
    public function offerDayRates(): array
    {
        return $this->dayRates('offer_day_rate_');
    }

    /**
     * Marketing ad per-day price by days (empty while marketing is free).
     *
     * @return array<string, int>
     */
    public function marketingAdDayRates(): array
    {
        return $this->get('marketing_paid') ? $this->dayRates('marketing_ad_day_rate_') : [];
    }

    /**
     * The fee for publishing today's offers that run $days days (total, however many services).
     */
    public function offerFee(int $days): int
    {
        return $this->offerDayRates()[(string) $days] ?? (int) round((float) $this->get('offer_publishing_fee'));
    }

    /**
     * [day_price, fee] of a marketing ad that runs $days days.
     *
     * @return array{0: int, 1: int}
     */
    public function marketingAdFee(int $days): array
    {
        $days = max(1, $days);
        if ($rate = $this->marketingAdDayRates()[(string) $days] ?? null) {
            return [$rate, $rate * $days];
        }
        $fee = (int) round($this->adFee());

        return [(int) round($fee / $days), $fee];
    }

    private function dayRates(string $prefix): array
    {
        $rates = [];
        foreach (self::RATE_DAYS as $days) {
            $value = (int) round((float) $this->get($prefix . $days));
            if ($value > 0) {
                $rates[(string) $days] = $value;
            }
        }

        return $rates;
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
