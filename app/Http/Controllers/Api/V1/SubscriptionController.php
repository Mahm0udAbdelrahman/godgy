<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Trainee\FreezeRequest;
use App\Http\Requests\V1\Trainee\SellRequest;
use App\Http\Resources\V1\SubscriptionResource;
use App\Models\Subscription;
use App\Services\Api\FreezeService;
use App\Services\Api\SubscriptionService;
use App\Services\SubscriptionSaleService;
use App\Support\ApiFormat;
use App\Traits\ApiV1Response;
use Illuminate\Http\Request;

/**
 * Trainee plans (contract §4.9).
 */
class SubscriptionController extends Controller
{
    use ApiV1Response;

    public function __construct(private SubscriptionService $subscriptions, private FreezeService $freezes) {}

    public function index(Request $request)
    {
        return $this->data(SubscriptionResource::collection($this->subscriptions->list($request->user()))->resolve());
    }

    public function show(Request $request, int $subscription)
    {
        return $this->data($this->resource($this->owned($request, $subscription)));
    }

    public function freezeQuote(Request $request, int $subscription)
    {
        $request->validate(['days' => 'required|integer']);
        $quote = $this->freezes->quote($request->user(), $this->owned($request, $subscription), $request->integer('days'));

        return $this->data([
            'days'          => $quote['days'],
            'fee'           => $quote['fee'],
            'ends_at_after' => ApiFormat::timestamp($quote['ends_at_after']),
        ]);
    }

    public function freeze(FreezeRequest $request, int $subscription)
    {
        $plan = $this->owned($request, $subscription);
        $freeze = $this->freezes->request($request->user(), $plan, $request->validated());

        return $this->data($this->resource($plan), __('Your plan is frozen until :date. Pay EGP :fee at the gym when you unfreeze.', [
            'date' => ApiFormat::date($freeze->ends_at),
            'fee'  => (int) round((float) $freeze->fee),
        ]));
    }

    public function unfreeze(Request $request, int $subscription)
    {
        $plan    = $this->owned($request, $subscription);
        $message = $this->freezes->unfreeze($request->user(), $plan);

        return $this->data($this->resource($plan), $message);
    }

    public function checkIn(Request $request, int $subscription)
    {
        $plan = $this->owned($request, $subscription);
        $this->subscriptions->checkIn($request->user(), $plan);

        return $this->data($this->resource($plan), __("Checked in — have a great workout!"));
    }

    public function renew(Request $request, int $subscription)
    {
        $plan = $this->owned($request, $subscription);
        $this->subscriptions->renew($request->user(), $plan);

        return $this->data($this->resource($plan), __('Renewal requested — pay in cash at the gym.'));
    }

    public function sell(SellRequest $request, int $subscription, SubscriptionSaleService $sales)
    {
        $plan    = $this->owned($request, $subscription);
        $listing = $sales->sell($request->user(), $plan, (int) $request->integer('asking_price'));

        return $this->data([
            'listing_id'   => $listing->id,
            'subscription' => $this->resource($plan),
        ], __('Your plan is on the market.'));
    }

    private function owned(Request $request, int $id): Subscription
    {
        $plan = Subscription::find($id) ?? throw BusinessException::notFound(__('Plan not found.'));
        $this->subscriptions->assertOwner($request->user(), $plan);

        return $plan;
    }

    private function resource(Subscription $subscription): array
    {
        return (new SubscriptionResource($subscription->fresh(SubscriptionService::relations())))->resolve();
    }
}
