<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Gym;
use App\Models\Service;
use App\Services\AuditLogger;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * Switches (GODGY admin template · A5): service visibility for all gyms, the
 * platform-wide feature switches and the governorates where GODGY is live.
 * Each switch sends PATCH { enabled: bool } and gets { message } back.
 */
class SwitchController extends Controller implements HasMiddleware
{
    /** Feature switch key => setting key */
    public const FEATURES = [
        'freeze'      => 'feature_freeze_enabled',
        'negotiation' => 'feature_negotiation_enabled',
        'sale'        => 'feature_sale_enabled',
        'offers'      => 'feature_offers_enabled',
    ];

    public function __construct(private SettingService $settings) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:settings-index', only: ['index']),
            new Middleware('permission:services-update', only: ['service']),
            new Middleware('permission:settings-update', only: ['feature']),
            new Middleware('permission:locations-update', only: ['governorate']),
        ];
    }

    public function index()
    {
        $values = $this->settings->all();
        $gymsPerCity = Gym::selectRaw('city_id, COUNT(*) as total')->groupBy('city_id')->pluck('total', 'city_id');

        $features = [
            ['key' => 'freeze',      'name' => __('Subscription freeze'),   'note' => __('Trainees can pause a subscription for a fee')],
            ['key' => 'negotiation', 'name' => __('Price negotiation'),     'note' => __('Trainees can send a price offer to the gym')],
            ['key' => 'sale',        'name' => __('Subscription resale'),   'note' => __('Trainees can sell the rest of a subscription')],
            ['key' => 'offers',      'name' => __('Gym offers'),            'note' => __('Gyms can publish paid offers')],
        ];
        foreach ($features as &$f) {
            $f['enabled'] = (bool) $values[self::FEATURES[$f['key']]];
        }

        return view('dashboard.pages.switches.index', [
            'services'     => Service::orderBy('sort')->get(),
            'features'     => $features,
            'governorates' => City::with('country')->orderBy('name_ar')->get()->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name_ar, 'country' => $c->country?->name_ar,
                'gyms' => (int) ($gymsPerCity[$c->id] ?? 0), 'enabled' => (bool) $c->is_active,
            ]),
        ]);
    }

    public function service(Request $request, Service $service): JsonResponse
    {
        $enabled = $request->validate(['enabled' => 'required|boolean'])['enabled'];
        $service->update(['is_visible' => $enabled]);
        AuditLogger::log('service_visibility_changed', $service, [], ['is_visible' => $service->is_visible]);

        return response()->json(['message' => $enabled
            ? __(':name is visible again at all gyms.', ['name' => $service->name_ar])
            : __(':name is hidden at all gyms.', ['name' => $service->name_ar])]);
    }

    public function feature(Request $request, string $key): JsonResponse
    {
        abort_unless(isset(self::FEATURES[$key]), 404);
        $enabled = $request->validate(['enabled' => 'required|boolean'])['enabled'];
        $setting = self::FEATURES[$key];

        $old = $this->settings->get($setting);
        $this->settings->set([$setting => $enabled]);
        AuditLogger::log('settings_updated', null, [$setting => $old], [$setting => $enabled]);

        return response()->json(['message' => $enabled ? __('Switched on.') : __('Switched off.')]);
    }

    public function governorate(Request $request, City $city): JsonResponse
    {
        $enabled = $request->validate(['enabled' => 'required|boolean'])['enabled'];
        $city->update(['is_active' => $enabled]);
        AuditLogger::log('city_toggled', $city, [], ['is_active' => $city->is_active]);

        return response()->json(['message' => $enabled
            ? __(':name is live.', ['name' => $city->name_ar])
            : __(':name is off.', ['name' => $city->name_ar])]);
    }
}
