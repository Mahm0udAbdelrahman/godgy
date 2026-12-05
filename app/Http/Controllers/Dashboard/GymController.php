<?php

namespace App\Http\Controllers\Dashboard;

use App\Traits\HasResourcePermissions;
use Illuminate\Routing\Controllers\HasMiddleware;

use App\Traits\HasImage;
use Illuminate\Http\Request;
use App\Models\City;
use App\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\Gym\StoreGymRequest;
use App\Http\Requests\Dashboard\Gym\UpdateGymRequest;
use Illuminate\Support\Facades\Session;
use App\Http\Requests\Dashboard\User\{StoreUserRequest, UpdateUserRequest};
use App\Services\Dashboard\GymService;

class GymController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'gyms';

    public function __construct(public GymService $gymService) {}
    use HasImage;
    public function index(Request $request)
    {
        $gyms = $this->gymService->index();
        return view('dashboard.pages.gyms.index', compact('gyms'));
    }
    public function create()
    {
        $cities = $this->cities();

        return view('dashboard.pages.gyms.create', compact('cities'));
    }

    /**
     * Add another gym for an existing gym owner.
     */
    public function addGym(User $owner)
    {
        abort_unless($owner->isGymOwner(), 404);
        $cities = $this->cities();

        return view('dashboard.pages.gyms.add_gym', compact('owner', 'cities'));
    }

    public function storeGym(Request $request, User $owner)
    {
        abort_unless($owner->isGymOwner(), 404);
        $data = $request->validate(StoreGymRequest::gymRules(), [], (new StoreGymRequest)->attributes());
        $this->gymService->storeGym($owner, $data['gym']);

        Session::flash('message', ['type' => 'success', 'text' => __('Gym created successfully')]);
        return redirect()->route('Admin.gyms.show', $owner);
    }

    private function cities()
    {
        return City::with('regions')->orderByDesc('is_active')->orderBy('name_ar')->get();
    }

    public function store(StoreGymRequest $storeGymRequest)
    {

        $data = $storeGymRequest->validated();
        $this->gymService->store($data);

        Session::flash('message', ['type' => 'success', 'text' => __('Gym created successfully')]);
        return redirect()->route('Admin.gyms.index');
    }

    public function show($id)
    {
        $gym = $this->gymService->show($id)->load(['wallet', 'ownedGyms.city']);
        return view('dashboard.pages.gyms.show', compact('gym'));
    }

    public function edit(User $gym)
    {
  
        return view('dashboard.pages.gyms.edit', compact('gym'));
    }

    public function update($id, UpdateGymRequest $updateGymRequest)
    {

        $data = $updateGymRequest->validated();
        $this->gymService->update($id, $data);
        Session::flash('message', ['type' => 'success', 'text' => __('Gym updated successfully')]);
        return redirect()->route('Admin.gyms.index');
    }

    public function destroy(string $id)
    {
        $this->gymService->destroy($id);

        return redirect()->route('Admin.gyms.index')->with('success', 'Gym Successfully.');
    }

    public function bulkDelete(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
        ]);

        $this->gymService->bulkDelete($request->ids);

        return redirect()->back()->with('success', 'Gym deleted successfully');
    }
}
