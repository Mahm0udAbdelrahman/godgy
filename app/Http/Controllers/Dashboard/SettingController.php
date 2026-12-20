<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\TopupPackage;
use App\Services\AuditLogger;
use App\Services\SettingService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

/**
 * Platform settings: OTP switch, commissions, freeze & sale fees, feature switches,
 * low balance alert, marketing price, transfer numbers.
 */
class SettingController extends Controller implements HasMiddleware
{
    public function __construct(private SettingService $settings) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:settings-index', only: ['index', 'commissions']),
            new Middleware('permission:settings-update', only: ['update', 'updateCommissions']),
        ];
    }

    public function index()
    {
        $values = $this->settings->all();
        // freeze, resale and renewal live on the Commissions page
        $groups = collect(SettingService::DEFAULTS)->except(SettingService::COMMISSIONS_PAGE)
            ->map(fn ($meta, $key) => ['key' => $key, 'type' => $meta[1], 'group' => $meta[2]])->groupBy('group');

        return view('dashboard.pages.settings.index', compact('values', 'groups'));
    }

    public function update(Request $request)
    {
        $rules = collect(SettingService::DEFAULTS)->except(SettingService::COMMISSIONS_PAGE)->map(fn ($meta) => match ($meta[1]) {
            'bool'    => 'nullable|boolean',
            'int'     => 'required|integer|min:0',
            'decimal' => 'required|numeric|min:0',
            default   => 'nullable|string|max:255',
        })->all();
        $data = $request->validate($rules);
        foreach (collect(SettingService::DEFAULTS)->except(SettingService::COMMISSIONS_PAGE) as $key => $meta) {
            if ($meta[1] === 'bool') {
                $data[$key] = $request->boolean($key);
            }
        }

        $old = $this->settings->all();
        $this->settings->set($data);
        AuditLogger::log('settings_updated', null, array_diff_assoc(array_map('strval', $old), array_map('strval', $this->settings->all())), array_diff_assoc(array_map('strval', $this->settings->all()), array_map('strval', $old)));

        $this->flash(__('Settings saved'));

        return back();
    }

    /**
     * Commissions, packages & fees (GODGY admin template · A4): every money rule
     * of the platform on one page.
     */
    public function commissions()
    {
        return view('dashboard.pages.settings.commissions', [
            'values'   => $this->settings->all(),
            'services' => Service::orderBy('sort')->get(),
            'packages' => TopupPackage::orderBy('sort')->get(),
        ]);
    }

    public function updateCommissions(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'rates'                     => 'array',
            'rates.*'                   => 'required|numeric|between:0,100',
            'packages'                  => 'array',
            'packages.*.name_ar'        => 'required|string|max:100',
            'packages.*.name_en'        => 'required|string|max:100',
            'packages.*.price'          => 'required|numeric|min:1',
            'packages.*.credit'         => 'required|numeric|min:1',
            'freeze_fee_rate'           => 'required|numeric|between:0,100',
            'freeze_platform_share'     => 'required|numeric|between:0,100',
            'sale_seller_fee_rate'      => 'required|numeric|between:0,100',
            'sale_buyer_fee_rate'       => 'required|numeric|between:0,100',
            'sale_platform_rate'        => 'required|numeric|between:0,100',
            'resale_min_accept_percent' => 'sometimes|required|numeric|between:0,100',
            'freeze_packages'           => ['sometimes', 'required', 'regex:/^\s*\d{1,2}(\s*,\s*\d{1,2})*\s*$/'],
            'renewal_window_days'       => 'sometimes|required|integer|min:0|max:30',
            'low_balance_threshold'     => 'required|numeric|min:0',
            'low_balance_repeat_hours'  => 'required|integer|min:1|max:168',
            'owner_signup_credit'       => 'sometimes|required|numeric|min:0',
            'marketing_fee'             => 'required|numeric|min:0',
            'offer_publishing_fee'      => 'required|numeric|min:0',
            'offer_day_rate_1'          => 'nullable|numeric|min:0',
            'offer_day_rate_2'          => 'nullable|numeric|min:0',
            'offer_day_rate_3'          => 'nullable|numeric|min:0',
            'marketing_ad_day_rate_1'   => 'nullable|numeric|min:0',
            'marketing_ad_day_rate_2'   => 'nullable|numeric|min:0',
            'marketing_ad_day_rate_3'   => 'nullable|numeric|min:0',
        ]);
        if (isset($data['freeze_packages'])) {
            // "3, 7,10" → "3,7,10": 1–30 days each, no repeats, in order
            $days = collect(explode(',', $data['freeze_packages']))->map(fn ($d) => (int) trim($d))->unique()->sort()->values();
            if ($days->isEmpty() || $days->first() < 1 || $days->last() > 30) {
                throw \Illuminate\Validation\ValidationException::withMessages(['freeze_packages' => __('Freeze lengths must be between 1 and 30 days.')]);
            }
            $data['freeze_packages'] = $days->implode(',');
        }
        foreach (['offer_day_rate_', 'marketing_ad_day_rate_'] as $prefix) {
            foreach (SettingService::RATE_DAYS as $days) {
                $data[$prefix . $days] = (float) ($data[$prefix . $days] ?? 0);
            }
        }

        DB::transaction(function () use ($request, $user, $data) {
            if ($user->can('services-update')) {
                foreach ($data['rates'] ?? [] as $id => $rate) {
                    $service = Service::find($id);
                    if ($service && (float) $service->commission_rate !== (float) $rate) {
                        $old = $service->commission_rate;
                        $service->update(['commission_rate' => $rate]);
                        AuditLogger::log('service_updated', $service, ['commission_rate' => $old], ['commission_rate' => $rate]);
                    }
                }
            }

            if ($user->can('topup_packages-update')) {
                foreach ($data['packages'] ?? [] as $id => $values) {
                    $package = TopupPackage::find($id);
                    if ($package) {
                        $old = $package->only(array_keys($values));
                        $package->update($values);
                        if ($package->wasChanged()) {
                            AuditLogger::log('topup_package_updated', $package, $old, $package->only(array_keys($values)));
                        }
                    }
                }
            }

            $keys = ['freeze_fee_rate', 'freeze_platform_share', 'sale_seller_fee_rate', 'sale_buyer_fee_rate', 'sale_platform_rate', 'renewal_window_days',
                     'resale_min_accept_percent', 'freeze_packages',
                     'low_balance_threshold', 'low_balance_repeat_hours', 'owner_signup_credit', 'marketing_fee', 'offer_publishing_fee',
                     'offer_day_rate_1', 'offer_day_rate_2', 'offer_day_rate_3',
                     'marketing_ad_day_rate_1', 'marketing_ad_day_rate_2', 'marketing_ad_day_rate_3'];
            $new = array_intersect_key($data, array_flip($keys)) + ['marketing_paid' => $request->boolean('marketing_paid')];
            $old = array_intersect_key($this->settings->all(), $new);
            $this->settings->set($new);
            $after = array_intersect_key($this->settings->all(), $new);
            $changed = array_diff_assoc(array_map('strval', $after), array_map('strval', $old));
            if ($changed) {
                AuditLogger::log('settings_updated', null, array_intersect_key($old, $changed), $changed);
            }
        });

        $this->flash(__('Settings saved.'));

        return redirect()->route('Admin.settings.commissions');
    }
}
