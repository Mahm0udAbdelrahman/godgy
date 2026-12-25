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
        $request->validate(['code' => 'nullable|string|max:20']);
        $gymRequest = $this->requests->find($this->findRequest($id), $request->user(), true);

        return $this->message($this->requests->confirm($gymRequest, $request->user(), $request->input('code')));
    }

    public function reject(Request $request, int $id)
    {
        $request->validate(['reason' => 'nullable|string|max:255']);
        $gymRequest = $this->requests->find($this->findRequest($id), $request->user(), true);

        return $this->message($this->requests->reject($gymRequest, $request->user(), $request->input('reason')));
    }

    public function advance(Request $request, int $id)
    {
        $gymRequest = $this->requests->find($this->findRequest($id), $request->user(), true);
        [$gymRequest, $message] = $this->requests->advance($gymRequest, $request->user());

        return $this->data($this->requests->details($gymRequest->load(['trainee', 'requestable'])), $message);
    }

    /**
     * Orders tab "Trainee bookings": today's bookings at the gym (§7.6 OwnerBooking).
     */
    public function bookings(Request $request)
    {
        $request->validate([
            'gym_id'    => 'required|integer',
            'branch_id' => 'nullable|integer',
            'day'       => 'nullable|in:today',
        ]);
        $gym = $this->gymFromRequest(StaffPermissionEnum::CONFIRM_FREEZE_RESALE->value);

        return $this->data(['bookings' => $this->requests->todaysBookings($gym, $request->integer('branch_id') ?: null)]);
    }

    /**
     * Seller payouts: money of resold plans the sellers haven't confirmed yet. The gym marks one paid
     * with its pending request (`request_id`, POST /owner/requests/{id}/confirm).
     */
    public function payouts(Request $request, \App\Services\SellerPayoutService $payouts)
    {
        $request->validate(['gym_id' => 'required|integer']);
        $gym = $this->gymFromRequest(StaffPermissionEnum::CONFIRM_FREEZE_RESALE->value);

        return $this->data(['payouts' => $payouts->openAt($gym)]);
    }

    /**
     * Block a trainee from this gym (Orders tab).
     */
    public function block(Request $request, int $trainee)
    {
        $request->validate(['gym_id' => 'required|integer']);
        $gym = $this->gymFromRequest(StaffPermissionEnum::CONFIRM_FREEZE_RESALE->value);

        return $this->message($this->requests->block($gym, $request->user(), $trainee));
    }

    private function findRequest(int $id): GymRequest
    {
        return GymRequest::with(['gym', 'trainee', 'requestable'])->find($id)
            ?? throw \App\Exceptions\BusinessException::notFound(__('This request was already handled.'));
    }
}
