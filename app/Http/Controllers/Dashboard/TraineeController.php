<?php

namespace App\Http\Controllers\Dashboard;

use App\Traits\HasResourcePermissions;
use Illuminate\Routing\Controllers\HasMiddleware;

use App\Traits\HasImage;
use Illuminate\Http\Request;
use App\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Session;
use App\Http\Requests\Dashboard\Trainee\{StoreTraineeRequest, UpdateTraineeRequest};
use App\Services\Dashboard\TraineeService;

class TraineeController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'trainees';

    public function __construct(public TraineeService $traineeService) {}
    use HasImage;
    public function index(Request $request)
    {
        $trainees = $this->traineeService->index();
        return view('dashboard.pages.trainees.index', compact('trainees'));
    }
    public function create()
    {
        return view('dashboard.pages.trainees.create');
    }

    public function store(StoreTraineeRequest $storeTraineeRequest)
    {

        $data = $storeTraineeRequest->validated();
        $this->traineeService->store($data);

        Session::flash('message', ['type' => 'success', 'text' => __('Trainee created successfully')]);
        return redirect()->route('Admin.trainees.index');
    }

    public function show($id)
    {
        $trainee = $this->traineeService->show($id);
        return view('dashboard.pages.trainees.show', compact('trainee'));
    }

    public function edit(User $trainee)
    {
        return view('dashboard.pages.trainees.edit', compact('trainee'));
    }

    public function update($id, UpdateTraineeRequest $updateTraineeRequest)
    {

        $data = $updateTraineeRequest->validated();
        $this->traineeService->update($id, $data);
        Session::flash('message', ['type' => 'success', 'text' => __('Trainee updated successfully')]);
        return redirect()->route('Admin.trainees.index');
    }

    public function destroy(string $id)
    {
        $this->traineeService->destroy($id);

        return redirect()->route('Admin.trainees.index')->with('success', 'Trainee Successfully.');
    }

    public function bulkDelete(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
        ]);

        $this->traineeService->bulkDelete($request->ids);

        return redirect()->back()->with('success', 'trainees deleted successfully');
    }
}
