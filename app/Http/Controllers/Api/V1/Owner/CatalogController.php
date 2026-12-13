<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Enums\StaffPermissionEnum;
use App\Http\Requests\V1\Owner\NegotiationSettingsRequest;
use App\Http\Requests\V1\Owner\OfferRequest;
use App\Http\Requests\V1\Owner\ServiceRequest;
use App\Models\Gym;
use App\Models\GymService;
use App\Services\Gym\CatalogService;
use Illuminate\Http\Request;

/**
 * Services and pricing (§8.5) and bundle offers (§8.9).
 */
class CatalogController extends OwnerController
{
    public function __construct(private CatalogService $catalog) {}

    public function services(Gym $gym)
    {
        $this->authorizeGym($gym);

        // only bookable services: active, and their catalog type not hidden by admin
        $services = $gym->services()->available()->with(['service', 'priceTiers'])->oldest('id')->get();

        return $this->data($services->map(fn (GymService $s) => $this->catalog->pricing($s))->values()->all());
    }

    public function storeService(ServiceRequest $request, Gym $gym)
    {
        $service = $this->catalog->saveService($gym, $request->validated());

        return $this->data($this->catalog->pricing($service), __('Saved & published.'), 201);
    }

    public function updateService(ServiceRequest $request, GymService $service)
    {
        $service = $this->catalog->saveService($service->gym, $request->validated(), $service);

        return $this->data($this->catalog->pricing($service), __('Saved & published.'));
    }

    public function status(Request $request, GymService $service)
    {
        $this->authorizeGym($service->gym, StaffPermissionEnum::EDIT_PRICES_TIMES->value);
        $request->validate(['is_active' => 'required|boolean']);
        $active  = $request->boolean('is_active');
        $service = $this->catalog->setActive($service, $active);

        return $this->data(
            $this->catalog->pricing($service),
            $active ? __('The service is shown to trainees.') : __('The service is paused — trainees no longer see it.'),
        );
    }

    public function negotiation(NegotiationSettingsRequest $request, Gym $gym)
    {
        $this->catalog->saveNegotiation($gym, $request->validated()['services']);

        return $this->data(['services' => $this->allPricing($gym)], __('Saved.'));
    }

    public function negotiationStats(Gym $gym)
    {
        $this->authorizeGym($gym);

        return $this->data($this->catalog->negotiationStats($gym));
    }

    public function offers(Gym $gym)
    {
        $this->authorizeGym($gym, StaffPermissionEnum::SWITCHES_ADS->value);
        $offers = $gym->offers()->with('services.priceTiers')->latest()->get();

        return $this->data($offers->map(fn ($o) => $this->catalog->ownerOffer($o))->values());
    }

    public function storeOffer(OfferRequest $request, Gym $gym)
    {
        $days   = $request->integer('duration_days');
        $offers = $this->catalog->createOffers($gym, $request->items(), $request->input('reach'), $days, $request->payment());
        $message = match (true) {
            $offers->first()?->isPending() => __('Your offers were sent. They go live once we confirm your transfer.'),
            $days === 1                    => __('Your offers are live until tonight.'),
            default                        => __('Your offers are live for :days days.', ['days' => $days]),
        };

        return $this->data(
            ['offers' => $offers->map(fn ($offer) => $this->catalog->ownerOffer($offer))->values()->all()],
            $message,
            201,
        );
    }

    private function allPricing(Gym $gym): array
    {
        return $gym->services()->with(['service', 'priceTiers'])->oldest('id')->get()
            ->map(fn (GymService $s) => $this->catalog->pricing($s))->values()->all();
    }
}
