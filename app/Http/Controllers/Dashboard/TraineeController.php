<?php

namespace App\Http\Controllers\Dashboard;

use App\Traits\HasResourcePermissions;
use Illuminate\Routing\Controllers\HasMiddleware;

use App\Traits\HasImage;
use Illuminate\Http\Request;
use App\Models\User;
use App\Http\Controllers\Controller;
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

        $this->flash(__('Trainee created successfully'));
        return redirect()->route('Admin.trainees.index');
    }

    public function show($id)
    {
        $trainee = $this->traineeService->show($id);
        return view('dashboard.pages.trainees.show', compact('trainee'));
    }

    public function edit($id)
    {
        $trainee = $this->traineeService->find($id);

        return view('dashboard.pages.trainees.edit', compact('trainee'));
    }

    public function update($id, UpdateTraineeRequest $updateTraineeRequest)
    {

        $data = $updateTraineeRequest->validated();
        $this->traineeService->update($id, $data);
        $this->flash(__('Trainee updated successfully'));
        return redirect()->route('Admin.trainees.index');
    }

    public function destroy(string $id)
    {
        $this->traineeService->destroy($id);

        $this->flash(__('Deleted successfully'));

        return redirect()->route('Admin.trainees.index');
    }

    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids'   => 'required|array',
            'ids.*' => 'integer',
        ]);

        $count = $this->traineeService->bulkDelete($data['ids']);

        return $this->done(trans_choice(':count account deleted.|:count accounts deleted.', $count, ['count' => $count]));
    }
}
