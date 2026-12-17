<?php

namespace App\Http\Resources\V1;

use App\Models\GymOffer;
use App\Support\ApiFormat as F;
use App\Support\GymFacts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.8 GymDetails (gym page). Services tab = non-plans, Plans tab = monthly / quarterly.
 */
class GymDetailsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'name'         => $this->translated('name'),
            'is_open_now'  => GymFacts::isOpenNow($this->resource),
            'rating'       => round((float) $this->rating_avg, 1),
            'review_count' => (int) $this->rating_count,
            'area_name'    => $this->region?->translated('name') ?? '',
            'address'      => $this->address,
            'lat'          => $this->lat !== null ? (float) $this->lat : null,
            'lng'          => $this->lng !== null ? (float) $this->lng : null,
            'equipment'    => array_values($this->equipment ?? []),
            'cover_photo'  => F::url($this->cover ?? $this->images->first()?->path),
            'photos'       => $this->images->map(fn ($i) => F::url($i->path))->values()->all(),
            'is_favourite' => in_array($this->id, $request->attributes->get('favourite_gym_ids', [])),
            'services'     => GymServiceResource::collection($this->services->each->setRelation('gym', $this->resource))->resolve($request),
            // today's offers running at this gym, whatever their reach (the trainee is on its page)
            'offers'       => OfferAdResource::collection(GymOffer::newestPerService(
                $this->offers()->running()->with(['services.service', 'services.priceTiers', 'gym.region'])->latest('id')->get()
            ))->resolve($request),
        ];
    }
}
