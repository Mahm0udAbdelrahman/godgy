<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Trainee\BookingRequest;
use App\Http\Requests\V1\Trainee\NegotiationRequest;
use App\Http\Requests\V1\Trainee\ReviewRequest;
use App\Http\Resources\V1\BookingResource;
use App\Http\Resources\V1\ReviewResource;
use App\Models\Booking;
use App\Models\Rating;
use App\Services\Api\BookingService;
use App\Services\Api\NegotiationService;
use App\Services\CashPaymentService;
use App\Services\RatingService;
use App\Traits\ApiV1Response;
use Illuminate\Http\Request;

/**
 * Trainee bookings (contract §4.7, §4.8).
 */
class BookingController extends Controller
{
    use ApiV1Response;

    public function __construct(private BookingService $bookings, private CashPaymentService $payments) {}

    public function index(Request $request)
    {
        $request->validate(['scope' => 'nullable|in:upcoming,past']);

        return $this->paginated($this->bookings->list($request->user(), $request->query('scope'), $this->perPage()), BookingResource::class);
    }

    public function store(BookingRequest $request)
    {
        $booking = $this->bookings->create($request->user(), $request->validated());

        return $this->data($this->resource($booking), __('Booked — pay in cash at the gym.'), 201);
    }

    public function show(Request $request, int $booking)
    {
        return $this->data($this->resource($this->owned($request, $booking)));
    }

    public function cancel(Request $request, int $booking)
    {
        $booking = $this->bookings->cancel($request->user(), $this->owned($request, $booking));

        return $this->data($this->resource($booking), __('Booking cancelled — no fees.'));
    }

    public function approveCash(Request $request, int $booking)
    {
        $booking = $this->payments->approve($this->owned($request, $booking), $request->user());

        return $this->data($this->resource($booking), __('Thanks — the visit is closed.'));
    }

    public function dispute(Request $request, int $booking)
    {
        $request->validate(['reason' => 'nullable|string|max:500']);
        $booking = $this->payments->dispute($this->owned($request, $booking), $request->user(), $request->input('reason'));

        return $this->data($this->resource($booking), __('Disputed — the gym and the admin were told.'));
    }

    public function review(ReviewRequest $request, int $booking, RatingService $ratings)
    {
        $review = $ratings->reviewBooking($request->user(), $this->owned($request, $booking), $request->validated());

        return $this->data(new ReviewResource($review->load(['gym', 'booking.gymService.service', 'booking.gymOffer'])), __('Thanks for your rating.'), 201);
    }

    public function myReviews(Request $request)
    {
        $reviews = Rating::with(['gym', 'booking.gymService.service', 'booking.gymOffer'])
            ->where('trainee_id', $request->user()->id)->where('target', 'gym')
            ->latest()->paginate($this->perPage());

        return $this->paginated($reviews, ReviewResource::class);
    }

    /**
     * NegotiationOutcome; the message goes inside data. A decline is a 200.
     */
    public function negotiate(NegotiationRequest $request, NegotiationService $negotiation)
    {
        $result  = $negotiation->offerOnService($request->user(), $request->validated());
        $booking = $result['booking'];

        return $this->data([
            'result'        => $result['result'],
            'attempts_left' => $result['attempts_left'],
            'booking_id'    => $booking?->id,
            'booking'       => $booking ? $this->resource($booking) : null,
            'message'       => $result['message'],
        ], $result['message']);
    }

    private function owned(Request $request, int $id): Booking
    {
        $booking = Booking::find($id) ?? throw \App\Exceptions\BusinessException::notFound(__('Booking not found.'));
        $this->bookings->assertOwner($request->user(), $booking);

        return $booking;
    }

    private function resource(Booking $booking): array
    {
        return (new BookingResource($booking->fresh(BookingService::relations())))->resolve();
    }
}
