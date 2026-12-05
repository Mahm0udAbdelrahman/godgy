<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Enums\StaffPermissionEnum;
use App\Http\Requests\V1\Owner\BranchRequest;
use App\Http\Requests\V1\Owner\GymRequest;
use App\Http\Requests\V1\Owner\GymSubmitRequest;
use App\Http\Requests\V1\Owner\PhotosRequest;
use App\Http\Resources\V1\BranchResource;
use App\Http\Resources\V1\GymReviewResource;
use App\Http\Resources\V1\OwnerGymResource;
use App\Models\Gym;
use App\Models\Rating;
use App\Services\Gym\CatalogService;
use App\Services\Gym\GymManagementService;
use App\Services\Gym\OwnerInsightsService;
use Illuminate\Http\Request;

/**
 * Onboarding and gym management (§8.1), switches (§8.6), branches (§8.7) and reviews (§8.11).
 */
class GymController extends OwnerController
{
    private const SWITCHES = StaffPermissionEnum::SWITCHES_ADS->value;

    public function __construct(private GymManagementService $gyms) {}

    public function index(Request $request)
    {
        $gyms = Gym::with(OwnerGymResource::relations())->whereIn('id', $request->user()->accessibleGymIds())->oldest('id')->get();

        return $this->data(OwnerGymResource::collection($gyms)->resolve());
    }

    public function templates(CatalogService $catalog)
    {
        return $this->data($catalog->templates());
    }

    public function show(Gym $gym)
    {
        $this->authorizeGym($gym);

        return $this->data($this->resource($gym));
    }

    public function store(GymRequest $request)
    {
        $gym = $this->gyms->create($request->user(), $request->validated());

        return $this->data($this->resource($gym), __('Gym saved as a draft.'), 201);
    }

    public function update(GymRequest $request, Gym $gym)
    {
        return $this->data($this->resource($this->gyms->update($gym, $request->validated())), __('Saved.'));
    }

    public function addPhotos(PhotosRequest $request, Gym $gym)
    {
        $this->gyms->addPhotos($gym, $request->file('images', []));

        return $this->data($this->resource($gym), __('Photos uploaded.'));
    }

    public function removePhoto(Gym $gym, int $photo)
    {
        $this->authorizeOwner($gym);
        $this->gyms->removePhoto($gym, $photo);

        return $this->data($this->resource($gym), __('Photo removed.'));
    }

    public function submit(GymSubmitRequest $request, Gym $gym)
    {
        $gym = $this->gyms->submit($gym, $request->all(['equipment', 'services']) + ['equipment' => null]);

        return $this->data($this->resource($gym), __('Your gym was sent for review.'));
    }

    public function branches(Gym $gym)
    {
        $this->authorizeOwner($gym);

        return $this->data(BranchResource::collection($gym->branches()->withCount('staff')->orderByDesc('is_main')->oldest('id')->get())->resolve());
    }

    public function storeBranch(BranchRequest $request, Gym $gym)
    {
        $branch = $gym->branches()->create(['name' => trim($request->input('name')), 'is_main' => false, 'city_id' => $gym->city_id, 'region_id' => $gym->region_id]);
        $branch->staff_count = 0;

        return $this->data(new BranchResource($branch), __('Branch added.'), 201);
    }

    public function switches(Gym $gym)
    {
        $this->authorizeGym($gym, self::SWITCHES);

        return $this->data($this->gyms->switches($gym));
    }

    public function status(Request $request, Gym $gym)
    {
        $this->authorizeGym($gym, self::SWITCHES);
        $request->validate(['is_open' => 'required|boolean']);
        $open = $request->boolean('is_open');

        return $this->data(
            $this->gyms->switches($this->gyms->setOpen($gym, $open)),
            $open ? __('The gym is open — trainees can book again.') : __('The gym is closed — active plans are frozen for free.'),
        );
    }

    public function setSwitch(Request $request, Gym $gym, string $key)
    {
        $this->authorizeGym($gym, self::SWITCHES);
        if (! array_key_exists($key, GymManagementService::SWITCHES)) {
            throw \App\Exceptions\BusinessException::notFound(__('Unknown switch.'));
        }
        $request->validate(['enabled' => 'required|boolean']);

        return $this->data($this->gyms->setSwitch($gym, $key, $request->boolean('enabled')), __('Saved.'));
    }

    public function listing(Gym $gym, OwnerInsightsService $insights)
    {
        $this->authorizeGym($gym, self::SWITCHES);

        return $this->data($insights->listing($gym));
    }

    public function reviewsSummary(Gym $gym, OwnerInsightsService $insights)
    {
        $this->authorizeGym($gym);

        return $this->data($insights->ratingsSummary($gym));
    }

    public function reviews(Request $request, Gym $gym)
    {
        $this->authorizeGym($gym);
        $request->validate(['stars' => 'nullable|integer|between:1,5', 'with_comment' => 'nullable|in:0,1,true,false', 'sort' => 'nullable|in:newest']);

        $reviews = Rating::with(['trainee', 'booking.gymService.service', 'booking.gymOffer'])
            ->where('gym_id', $gym->id)->where('target', 'gym')
            ->when($request->filled('stars'), fn ($q) => $q->where('stars', $request->integer('stars')))
            ->when($request->boolean('with_comment'), fn ($q) => $q->whereNotNull('comment')->where('comment', '!=', ''))
            ->latest()
            ->paginate($this->perPage());

        return $this->paginated($reviews, fn (Rating $r) => GymReviewResource::forOwner($r)->resolve());
    }

    private function resource(Gym $gym): array
    {
        return (new OwnerGymResource($gym->fresh(OwnerGymResource::relations())))->resolve();
    }
}
