<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\AuditLogger;
use App\Traits\HasResourcePermissions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\Session;

/**
 * Service catalog: commission rate per service (same for all gyms) and the
 * admin visibility switch (applies to all gyms at once).
 */
class ServiceController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'services';

    public function index()
    {
        $services = Service::withCount('gymServices')->orderBy('sort')->get();

        return view('dashboard.pages.services.index', compact('services'));
    }

    public function store(Request $request)
    {
        $service = Service::create($this->validated($request));
        AuditLogger::log('service_created', $service, [], $service->toArray());
        Session::flash('message', ['type' => 'success', 'text' => __('Saved.')]);

        return back();
    }

    public function update(Request $request, Service $service)
    {
        $old = $service->only(['commission_rate', 'is_visible', 'name_ar', 'name_en', 'kind']);
        $service->update($this->validated($request));
        AuditLogger::log('service_updated', $service, $old, $service->only(['commission_rate', 'is_visible', 'name_ar', 'name_en']));
        Session::flash('message', ['type' => 'success', 'text' => __('Saved.')]);

        return back();
    }

    public function toggle(Service $service)
    {
        $service->update(['is_visible' => ! $service->is_visible]);
        AuditLogger::log('service_visibility_changed', $service, [], ['is_visible' => $service->is_visible]);
        Session::flash('message', ['type' => 'success', 'text' => __('Saved.')]);

        return back();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name_ar'         => 'required|string|max:100',
            'name_en'         => 'required|string|max:100',
            'description_ar'  => 'nullable|string|max:1000',
            'description_en'  => 'nullable|string|max:1000',
            'icon'            => 'nullable|string|max:100',
            'kind'            => ['required', \Illuminate\Validation\Rule::in(\App\Enums\ServiceKindEnum::values())],
            'commission_rate' => 'required|numeric|between:0,100',
            'sort'            => 'nullable|integer',
        ]) + ['is_visible' => $request->boolean('is_visible')];
    }
}
