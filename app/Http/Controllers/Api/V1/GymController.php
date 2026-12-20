<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Trainee\GymSearchRequest;
use App\Http\Resources\V1\GymDetailsResource;
use App\Http\Resources\V1\GymResource;
use App\Http\Resources\V1\GymReviewResource;
use App\Http\Resources\V1\OfferAdResource;
use App\Models\Gym;
use App\Models\GymOffer;
use App\Models\GymService;
use App\Models\Rating;
use App\Services\Api\BookingService;
use App\Services\Api\EngagementService;
use App\Services\Api\GymSearchService;
use App\Services\Api\NegotiationService;
use App\Exceptions\BusinessException;
use App\Traits\ApiV1Response;
use Illuminate\Http\Request;

/**
 * Discovery (contract §4.5–§4.8): search, gym page, reviews, favourites, offers, availability, negotiation state.
 */
class GymController extends Controller
{
    use ApiV1Response;

    public function __construct(private GymSearchService $search, private EngagementService $engagement) {}

    public function index(GymSearchRequest $request)
    {
        $request->attributes->set('favourite_gym_ids', $this->engagement->favouriteIds($request->user(), 'gym'));

        // stats: the price range of what the other filters keep — the filter sheet's slider bounds
        return $this->paginated($this->search->search($request->validated(), $this->perPage()), GymResource::class,
            $this->search->priceRange($request->validated()));
    }

    public function show(Request $request, int $gym)
    {
        $request->attributes->set('favourite_gym_ids', $this->engagement->favouriteIds($request->user(), 'gym'));

        return $this->data(new GymDetailsResource($this->search->show($gym)));
    }

    /**
     * GymReview list — public to trainees (short author names). Filters: stars, with_comment.
     */
    public function reviews(Request $request, int $gym)
    {
        $gym = $this->visibleGym($gym);
        $request->validate(['stars' => 'nullable|integer|between:1,5', 'with_comment' => 'nullable|in:0,1,true,false', 'sort' => 'nullable|in:newest']);
        $reviews = Rating::with(['trainee', 'booking.gymService.service', 'booking.gymOffer'])
            ->where('gym_id', $gym->id)->where('target', 'gym')
            ->when($request->filled('stars'), fn ($q) => $q->where('stars', $request->integer('stars')))
            ->when($request->boolean('with_comment'), fn ($q) => $q->whereNotNull('comment')->where('comment', '!=', ''))
            ->latest()->paginate($this->perPage());

        return $this->paginated($reviews, GymReviewResource::class);
    }

    /**
     * RatingsSummary — the average, the count and how many of each star (public).
     */
    public function reviewsSummary(int $gym, \App\Services\Gym\OwnerInsightsService $insights)
    {
        return $this->data($insights->ratingsSummary($this->visibleGym($gym)));
    }

    public function favourite(Request $request, int $gym)
    {
        $this->engagement->favourite($request->user(), $this->visibleGym($gym), true);

        return $this->message(__('Added to favourites.'));
    }

    public function unfavourite(Request $request, int $gym)
    {
        $gym = Gym::find($gym) ?? throw BusinessException::notFound(__('Gym not found.'));
        $this->engagement->favourite($request->user(), $gym, false);

        return $this->message(__('Removed from favourites.'));
    }

    /**
     * Today's live bundle offers: reach=area offers show in their area, reach=governorate in the whole governorate.
     */
    public function offers(Request $request)
    {
        $request->validate(['area_id' => 'nullable|integer', 'governorate_id' => 'nullable|integer']);
        $area = $request->integer('area_id');
        $gov  = $request->integer('governorate_id');

        $offers = GymOffer::running()
            ->whereHas('gym', fn ($q) => $q->visible()->where('offers_enabled', true))
            ->with(['gym.region', 'services.priceTiers'])
            ->when($area, fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('gym', fn ($g) => $g->where('region_id', $area))
                ->orWhere(fn ($r) => $r->where('reach', 'governorate')->whereHas('gym', fn ($g) => $g->whereIn('city_id', \App\Models\Region::whereKey($area)->select('city_id'))))))
            ->when(! $area && $gov, fn ($q) => $q->whereHas('gym', fn ($g) => $g->where('city_id', $gov)))
            ->latest('id')
            ->limit(50)
            ->get();
        // one offer per service: a newer offer on the same service replaces the older one
        $offers = GymOffer::newestPerService($offers);

        GymOffer::whereIn('id', $offers->pluck('id'))->increment('views');

        return $this->data(OfferAdResource::collection($offers)->resolve());
    }

    public function availability(Request $request, int $gym, int $service, BookingService $bookings)
    {
        $request->validate(['date' => 'nullable|date_format:Y-m-d']);   // a plan needs none
        $gym = $this->visibleGym($gym);
        $gymService = GymService::with('priceTiers')->available()->where('gym_id', $gym->id)->find($service)
            ?? throw BusinessException::notFound(__('Service not found.'));

        return $this->data($bookings->availability($gymService, $request->query('date')));
    }

    public function negotiation(Request $request, int $gym, NegotiationService $negotiation)
    {
        return $this->data($negotiation->status($request->user(), $this->visibleGym($gym)));
    }

    private function visibleGym(int $id): Gym
    {
        return Gym::visible()->find($id) ?? throw BusinessException::notFound(__('Gym not found.'));
    }
}
