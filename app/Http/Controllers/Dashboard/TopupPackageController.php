<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\TopupPackage;
use App\Services\AuditLogger;
use App\Traits\HasResourcePermissions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\Session;

/**
 * The three credit packages gym owners can buy.
 */
class TopupPackageController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'topup_packages';

    public function index()
    {
        $packages = TopupPackage::orderBy('sort')->get();

        return view('dashboard.pages.topup_packages.index', compact('packages'));
    }

    public function store(Request $request)
    {
        $package = TopupPackage::create($this->validated($request));
        AuditLogger::log('topup_package_created', $package, [], $package->toArray());
        Session::flash('message', ['type' => 'success', 'text' => __('Saved.')]);

        return back();
    }

    public function update(Request $request, TopupPackage $topupPackage)
    {
        $old = $topupPackage->toArray();
        $topupPackage->update($this->validated($request));
        AuditLogger::log('topup_package_updated', $topupPackage, $old, $topupPackage->toArray());
        Session::flash('message', ['type' => 'success', 'text' => __('Saved.')]);

        return back();
    }

    public function destroy(TopupPackage $topupPackage)
    {
        AuditLogger::log('topup_package_disabled', $topupPackage);
        $topupPackage->update(['is_active' => false]);
        Session::flash('message', ['type' => 'success', 'text' => __('Package disabled')]);

        return back();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name_ar'   => 'required|string|max:100',
            'name_en'   => 'required|string|max:100',
            'price'     => 'required|numeric|min:1',
            'credit'    => 'required|numeric|min:1',
            'sort'      => 'nullable|integer',
            'is_active' => 'nullable|boolean',
        ]) + ['is_active' => $request->boolean('is_active'), 'is_recommended' => $request->boolean('is_recommended')];
    }
}
