<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Enums\StaffPermissionEnum;
use App\Exceptions\BusinessException;
use App\Http\Requests\V1\Owner\ReceptionCheckRequest;
use App\Http\Requests\V1\Owner\ReceptionConfirmRequest;
use App\Http\Requests\V1\Owner\TraineeRatingRequest;
use App\Models\Booking;
use App\Services\Gym\ReceptionService;
use Illuminate\Http\Request;

/**
 * Reception desk (§8.4): check (a read), confirm (idempotent), operation (polled), rating.
 */
class ReceptionController extends OwnerController
{
    private const PERMISSION = StaffPermissionEnum::CONFIRM_ENTRY_CASH->value;

    public function __construct(private ReceptionService $reception) {}

    public function check(ReceptionCheckRequest $request)
    {
        $gym = $this->gymFromRequest(self::PERMISSION);

        return $this->data($this->reception->check($gym, $request->input('code'), $request->input('qr')));
    }

    public function confirm(ReceptionConfirmRequest $request, int $booking)
    {
        $gym     = $this->gymFromRequest(self::PERMISSION);
        $booking = $this->booking($booking);

        $result = $this->reception->confirm(
            $request->user(), $gym, $booking, $request->integer('amount_received'),
            $request->has('add_on_ids') ? (array) $request->input('add_on_ids') : null,
            $request->integer('branch_id') ?: null,
        );

        return $this->data($result, $booking->isTrial()
            ? __('Trial visit confirmed — enjoy the workout.')
            : __('Entry confirmed — the trainee approves the amount in the app.'));
    }

    public function operation(Request $request, int $booking)
    {
        $request->validate(['gym_id' => 'required|integer']);
        $gym = $this->gymFromRequest(self::PERMISSION);

        return $this->data($this->reception->operation($gym, $this->booking($booking)));
    }

    public function rating(TraineeRatingRequest $request, int $booking)
    {
        $gym = $this->gymFromRequest(self::PERMISSION);

        return $this->data($this->reception->rate($request->user(), $gym, $this->booking($booking), $request->validated()), __('Rating saved.'));
    }

    private function booking(int $id): Booking
    {
        return Booking::find($id) ?? throw BusinessException::notFound(__('Booking not found.'));
    }
}
