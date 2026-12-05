<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Services\AuditLogger;
use App\Traits\HasResourcePermissions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\Session;

/**
 * Countries, governorates (with the switch that opens the service there) and regions.
 */
class LocationController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'locations';

    public function index(Request $request)
    {
        $countries = Country::withCount('cities')->get();
        $cities    = City::with('country')->withCount('regions')
            ->when($request->query('country_id'), fn ($q, $v) => $q->where('country_id', $v))
            ->orderBy('name_ar')->get();
        $regions   = $request->query('city_id') ? Region::where('city_id', $request->query('city_id'))->get() : collect();

        return view('dashboard.pages.locations.index', compact('countries', 'cities', 'regions'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'kind'       => 'required|in:country,city,region',
            'name_ar'    => 'required|string|max:100',
            'name_en'    => 'required|string|max:100',
            'code'       => 'required_if:kind,country|nullable|string|max:3|unique:countries,code',
            'country_id' => 'required_if:kind,city|nullable|exists:countries,id',
            'city_id'    => 'required_if:kind,region|nullable|exists:cities,id',
        ]);

        $model = match ($data['kind']) {
            'country' => Country::create(['name_ar' => $data['name_ar'], 'name_en' => $data['name_en'], 'code' => strtoupper($data['code'])]),
            'city'    => City::create(['name_ar' => $data['name_ar'], 'name_en' => $data['name_en'], 'country_id' => $data['country_id'], 'is_active' => false]),
            'region'  => Region::create(['name_ar' => $data['name_ar'], 'name_en' => $data['name_en'], 'city_id' => $data['city_id']]),
        };

        AuditLogger::log($data['kind'] . '_created', $model);
        Session::flash('message', ['type' => 'success', 'text' => __('Saved.')]);

        return back();
    }

    /**
     * Governorate switch: start / stop the service in this governorate.
     */
    public function toggle(Request $request, string $kind, int $id)
    {
        $model = match ($kind) {
            'country' => Country::findOrFail($id),
            'city'    => City::findOrFail($id),
            'region'  => Region::findOrFail($id),
            default   => abort(404),
        };

        $model->update(['is_active' => ! $model->is_active]);
        AuditLogger::log($kind . '_toggled', $model, [], ['is_active' => $model->is_active]);
        Session::flash('message', ['type' => 'success', 'text' => __('Saved.')]);

        return back();
    }
}
