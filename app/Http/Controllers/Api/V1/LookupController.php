<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ServiceKindEnum;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Service;
use App\Services\SettingService;
use App\Traits\ApiV1Response;

/**
 * Governorates, areas and AppConfigs (contract §3.4, §3.5, §4.3). Rates are fractions.
 */
class LookupController extends Controller
{
    use ApiV1Response;

    public function governorates()
    {
        return $this->data(City::active()->orderBy('name_ar')->get()->map(fn (City $c) => [
            'id'   => $c->id,
            'name' => $c->translated('name'),
        ])->values());
    }

    public function areas(int $governorate)
    {
        $city = City::active()->find($governorate)
            ?? throw \App\Exceptions\BusinessException::notFound(__('Governorate not found.'));

        return $this->data($city->regions()->where('is_active', true)->get()->map(fn ($r) => [
            'id'             => $r->id,
            'governorate_id' => $r->city_id,
            'name'           => $r->translated('name'),
        ])->values());
    }

    public function appConfigs(SettingService $settings)
    {
        // commission is set per catalog service; the day-pass rate is the headline one
        $catalog = Service::where('is_visible', true)->orderBy('sort')->get();
        $rate    = (float) ($catalog->first(fn ($s) => $s->kind === ServiceKindEnum::DAY_PASS)?->commission_rate
            ?? $catalog->first()?->commission_rate ?? 10);

        return $this->data([
            'commission_rate'       => round($rate / 100, 4),
            'freeze_fee_rate'       => round((float) $settings->get('freeze_fee_rate') / 100, 4),
            'resale_buyer_fee_rate' => round((float) $settings->get('sale_buyer_fee_rate') / 100, 4),
            'resale_seller_fee_rate' => round((float) $settings->get('sale_seller_fee_rate') / 100, 4),
            'resale_platform_rate'  => round((float) $settings->get('sale_platform_rate') / 100, 4),
            'negotiation_attempts'  => (int) $settings->get('negotiation_max_attempts'),
            'renewal_window_days'   => (int) $settings->get('renewal_window_days'),
            'offer_publish_fee'     => (int) round((float) $settings->get('offer_publishing_fee')),
            'offer_day_rates'       => (object) $settings->offerDayRates(),
            'marketing_ad_fee'      => (int) round($settings->adFee()),
            'marketing_ad_day_rates' => (object) $settings->marketingAdDayRates(),
            'low_balance_threshold' => (int) round((float) $settings->get('low_balance_threshold')),
            'admin_transfer_number' => (string) $settings->get('vodafone_cash_number'),
            'freeze_options'        => array_values(array_map('intval', $settings->freezePackages())),
        ]);
    }
}
