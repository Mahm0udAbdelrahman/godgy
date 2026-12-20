<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\ServiceCategoryEnum;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\AuditLogger;
use App\Traits\HasResourcePermissions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;

/**
 * Service catalog: commission rate per service (same for all gyms) and the
 * admin visibility switch (applies to all gyms at once). Two sections — subscription
 * services and visit services; gyms can only offer rows from here.
 */
class ServiceController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'services';

    public function index(Request $request)
    {
        $category = ServiceCategoryEnum::tryFrom((string) $request->query('category')) ?? ServiceCategoryEnum::SUBSCRIPTION;
        $services = Service::withCount('gymServices')->where('category', $category->value)->orderBy('sort')->get();
        $counts   = Service::selectRaw('category, count(*) as total')->groupBy('category')->pluck('total', 'category');

        return view('dashboard.pages.services.index', compact('services', 'category', 'counts'));
    }

    /**
     * A new catalog row in one section; "also add to the other section" creates its twin there.
     */
    public function store(Request $request)
    {
        $data    = $this->validated($request);
        $created = [Service::create($data)];

        if ($request->boolean('add_twin')) {
            $twin = $data['category'] === ServiceCategoryEnum::SUBSCRIPTION->value ? ServiceCategoryEnum::VISIT : ServiceCategoryEnum::SUBSCRIPTION;
            $kind = $twin === ServiceCategoryEnum::VISIT ? \App\Enums\ServiceKindEnum::ADD_ON->value : $twin->kinds()[0];
            $created[] = Service::create(['category' => $twin->value, 'kind' => $kind] + $data);
        }
        foreach ($created as $service) {
            AuditLogger::log('service_created', $service, [], $service->toArray());
        }
        $this->flash(__('Saved.'));

        return back();
    }

    public function update(Request $request, Service $service)
    {
        $old  = $service->only(['commission_rate', 'is_visible', 'name_ar', 'name_en', 'kind']);
        $data = $this->validated($request, $service);
        // a row stays in its section: gyms already offer it as that kind of service
        unset($data['category']);
        $service->update($data);
        AuditLogger::log('service_updated', $service, $old, $service->only(['commission_rate', 'is_visible', 'name_ar', 'name_en']));
        $this->flash(__('Saved.'));

        return back();
    }

    public function toggle(Service $service)
    {
        $service->update(['is_visible' => ! $service->is_visible]);
        AuditLogger::log('service_visibility_changed', $service, [], ['is_visible' => $service->is_visible]);
        $this->flash(__('Saved.'));

        return back();
    }

    private function validated(Request $request, ?Service $service = null): array
    {
        $category = $service?->category
            ?? ServiceCategoryEnum::tryFrom((string) $request->input('category'))
            ?? ServiceCategoryEnum::VISIT;
        if (! $request->filled('kind') || $category === ServiceCategoryEnum::SUBSCRIPTION) {
            // a subscription row is offered monthly or quarterly by each gym; monthly is its default
            $request->merge(['kind' => $request->input('kind') ?: $category->kinds()[0]]);
        }

        return ['category' => $category->value] + $request->validate([
            'name_ar'         => 'required|string|max:100',
            'name_en'         => 'required|string|max:100',
            'description_ar'  => 'nullable|string|max:1000',
            'description_en'  => 'nullable|string|max:1000',
            'icon'            => 'nullable|string|max:100',
            'category'        => ['sometimes', \Illuminate\Validation\Rule::in(ServiceCategoryEnum::values())],
            'kind'            => ['required', \Illuminate\Validation\Rule::in($category->kinds())],
            'commission_rate' => 'required|numeric|between:0,100',
            'sort'            => 'nullable|integer',
        ]) + ['is_visible' => $request->boolean('is_visible')];
    }
}
