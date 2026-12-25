<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\BookingStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Gym;
use App\Services\CashPaymentService;
use App\Traits\HasResourcePermissions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Validation\Rule;

/**
 * Admin view of every gym's bookings: who booked, which service and window, and how it went.
 * Read-only, except settling an amount the trainee disputed.
 */
class BookingController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'bookings';

    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(BookingStatusEnum::class)],
            'gym_id' => 'nullable|integer',
            'q'      => 'nullable|string|max:100',
            'from'   => 'nullable|date',
            'to'     => 'nullable|date',
        ]);
        $status = $filters['status'] ?? null;

        // Tab counts and the summary follow every filter except the status tab itself
        $filtered = fn () => Booking::query()->filter($filters);

        $counts = $filtered()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $summary = [
            'total'    => (int) $counts->sum(),
            'today'    => $filtered()->whereDate('booking_date', today())->count(),
            'trainees' => $filtered()->distinct()->count('trainee_id'),
            'attended' => (float) $filtered()->whereIn('status', BookingStatusEnum::attended())->sum('price'),
        ];

        $bookings = $filtered()
            ->with(['trainee', 'gym', 'branch', 'gymService.service', 'gymOffer'])
            ->when($status, fn ($q, $v) => $q->where('status', $v))
            ->latest('booking_date')->latest('id')
            ->paginate(20)
            ->withQueryString();

        $gyms = Gym::orderBy('name_ar')->get(['id', 'name_ar', 'name_en']);

        return view('dashboard.pages.bookings.index', compact('bookings', 'counts', 'status', 'summary', 'gyms', 'filters'));
    }

    public function show(Booking $booking)
    {
        $booking->load([
            'trainee', 'gym.owner', 'branch', 'gymService.service', 'gymOffer', 'subscription',
            'payments' => fn ($q) => $q->with('receiver')->latest('id'),
            'review', 'sale',
        ]);

        // The trainee's other bookings at the same gym
        $history = Booking::with(['gymService.service', 'gymOffer'])
            ->where('gym_id', $booking->gym_id)
            ->where('trainee_id', $booking->trainee_id)
            ->whereKeyNot($booking->id)
            ->latest('booking_date')
            ->take(10)
            ->get();

        return view('dashboard.pages.bookings.show', compact('booking', 'history'));
    }

    /**
     * Settle a disputed amount with what the trainee really paid; 0 cancels the booking.
     */
    public function settleDispute(Request $request, Booking $booking, CashPaymentService $payments)
    {
        $data = $request->validate(['amount' => 'required|integer|min:0|max:1000000']);
        $payments->settleDispute($booking, $request->user(), (int) $data['amount']);

        return $this->done((int) $data['amount'] > 0 ? __('Dispute settled — both sides were told.') : __('Booking cancelled — both sides were told.'));
    }
}
