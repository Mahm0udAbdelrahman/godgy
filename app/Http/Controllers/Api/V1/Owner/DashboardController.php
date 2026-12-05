<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Enums\GymRequestTypeEnum;
use App\Enums\StaffPermissionEnum;
use App\Models\GymRequest;
use App\Services\Gym\OwnerInsightsService;
use App\Services\Gym\OwnerRequestService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Owner home (§8.2) and the pending-requests queue (§8.3).
 */
class DashboardController extends OwnerController
{
    public function __construct(private OwnerRequestService $requests) {}

    public function dashboard(Request $request, OwnerInsightsService $insights)
    {
        $request->validate(['gym_id' => 'required|integer', 'branch_id' => 'nullable|integer']);
        $gym = $this->gymFromRequest();

        return $this->data($insights->dashboard($gym, $request->integer('branch_id') ?: null));
    }

    public function requests(Request $request)
    {
        $request->validate([
            'gym_id'    => 'required|integer',
            'branch_id' => 'nullable|integer',
            'type'      => ['nullable', Rule::in(GymRequestTypeEnum::values())],
        ]);
        $gym = $this->gymFromRequest(StaffPermissionEnum::CONFIRM_FREEZE_RESALE->value);

        $page = $this->requests->list($request->user(), $gym->id, $request->integer('branch_id') ?: null, $request->query('type'), $this->perPage());

        return $this->paginated($page, fn (GymRequest $r) => $this->requests->row($r));
    }

    public function show(Request $request, int $id)
    {
        $gymRequest = $this->requests->find($this->findRequest($id), $request->user(), false);

        return $this->data($this->requests->details($gymRequest));
    }

    public function confirm(Request $request, int $id)
    {
        $gymRequest = $this->requests->find($this->findRequest($id), $request->user(), true);

        return $this->message($this->requests->confirm($gymRequest, $request->user()));
    }

    public function reject(Request $request, int $id)
    {
        $request->validate(['reason' => 'nullable|string|max:255']);
        $gymRequest = $this->requests->find($this->findRequest($id), $request->user(), true);
        $this->requests->reject($gymRequest, $request->user(), $request->input('reason'));

        return $this->message(__('Rejected — the trainee was told.'));
    }

    public function advance(Request $request, int $id)
    {
        $gymRequest = $this->requests->find($this->findRequest($id), $request->user(), true);
        [$gymRequest, $message] = $this->requests->advance($gymRequest, $request->user());

        return $this->data($this->requests->details($gymRequest->load(['trainee', 'requestable'])), $message);
    }

    private function findRequest(int $id): GymRequest
    {
        return GymRequest::with(['gym', 'trainee', 'requestable'])->find($id)
            ?? throw \App\Exceptions\BusinessException::notFound(__('This request was already handled.'));
    }
}
