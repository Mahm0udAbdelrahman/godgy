<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MarketingCategoryEnum;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Common\MarketingAdRequest;
use App\Http\Resources\V1\MarketingAdResource;
use App\Models\MarketingAd;
use App\Services\Api\EngagementService;
use App\Services\MarketingService;
use App\Traits\ApiV1Response;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Marketing ads (contract §4.11 browse, §8.10 posting).
 */
class MarketingController extends Controller
{
    use ApiV1Response;

    public function __construct(private MarketingService $marketing, private EngagementService $engagement) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'category' => ['nullable', Rule::in(MarketingCategoryEnum::values())],
            'mine'     => 'nullable|in:true,false,1,0',
        ]);
        $request->attributes->set('favourite_ad_ids', $this->engagement->favouriteIds($request->user(), 'marketing_ad'));

        $ads = $this->marketing->list($request->user(), $filters, $this->perPage());
        MarketingAd::whereIn('id', $ads->pluck('id'))->increment('views');

        return $this->paginated($ads, MarketingAdResource::class);
    }

    public function store(MarketingAdRequest $request)
    {
        $ad = $this->marketing->create($request->user(), $request->validated() + [
            'images'  => $request->file('images', []),
            'receipt' => $request->file('receipt'),
        ]);

        return $this->data(new MarketingAdResource($ad->load('user')), __('Your ad was sent for review.'), 201);
    }

    public function favourite(Request $request, int $ad)
    {
        $this->engagement->favourite($request->user(), $this->find($ad), true);

        return $this->message(__('Added to favourites.'));
    }

    public function unfavourite(Request $request, int $ad)
    {
        $this->engagement->favourite($request->user(), $this->find($ad), false);

        return $this->message(__('Removed from favourites.'));
    }

    public function report(Request $request, int $ad)
    {
        $request->validate(['reason' => 'nullable|string|max:255']);
        $this->engagement->report($request->user(), $this->find($ad), $request->input('reason'));

        return $this->message(__('Thanks — the admin will look at it.'));
    }

    public function destroy(Request $request, int $ad)
    {
        $this->marketing->delete($request->user(), $this->find($ad));

        return $this->message(__('Your ad was deleted.'));
    }

    private function find(int $id): MarketingAd
    {
        return MarketingAd::find($id) ?? throw BusinessException::notFound(__('Ad not found.'));
    }
}
