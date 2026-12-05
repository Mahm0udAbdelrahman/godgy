<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Trainee\ListingOfferRequest;
use App\Http\Resources\V1\ListingResource;
use App\Models\SubscriptionSale;
use App\Services\Api\NegotiationService;
use App\Services\CodeGenerator;
use App\Services\SubscriptionSaleService;
use App\Support\ApiFormat;
use App\Support\GymFacts;
use App\Traits\ApiV1Response;
use Illuminate\Http\Request;

/**
 * Resale market (contract §4.10). There is no purchase endpoint: the gym walks the handover.
 */
class MarketController extends Controller
{
    use ApiV1Response;

    public function __construct(private SubscriptionSaleService $sales) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:100', 'area_id' => 'nullable|integer', 'plan_kind' => 'nullable|in:monthly,quarterly',
            'window' => 'nullable|in:peak,mid,off_peak', 'max_price' => 'nullable|integer|min:0', 'mine' => 'nullable|in:true,false,1,0',
        ]);

        return $this->paginated($this->sales->listings($request->user(), $filters, $this->perPage()), ListingResource::class);
    }

    public function show(int $listing)
    {
        return $this->data(new ListingResource($this->find($listing)->load(SubscriptionSaleService::relations())));
    }

    public function destroy(Request $request, int $listing)
    {
        $this->sales->withdraw($request->user(), $this->find($listing));

        return $this->message(__('Listing withdrawn — your plan is active again.'));
    }

    /**
     * TrialPass, directly in data.
     */
    public function trial(Request $request, int $listing)
    {
        $sale  = $this->find($listing);
        $trial = $this->sales->trial($request->user(), $sale);

        return $this->data([
            'listing_id' => $sale->id,
            'gym_name'   => (string) $sale->gym?->translated('name'),
            'code'       => $trial->code,
            'qr_payload' => CodeGenerator::qrPayload('trial', $trial->id),
            'date'       => ApiFormat::timestamp(GymFacts::now()->startOfDay()->utc()),
        ], __('Trial visit booked — show the code at the gym.'), 201);
    }

    /**
     * ListingOfferResult; the message goes inside data. A decline is a 200.
     */
    public function negotiate(ListingOfferRequest $request, int $listing, NegotiationService $negotiation)
    {
        $result = $negotiation->offerOnListing($request->user(), $this->find($listing), (int) $request->integer('offered_price'));

        return $this->data($result, $result['message']);
    }

    private function find(int $id): SubscriptionSale
    {
        return SubscriptionSale::find($id) ?? throw BusinessException::notFound(__('Listing not found.'));
    }
}
