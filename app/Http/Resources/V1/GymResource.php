<?php

namespace App\Http\Resources\V1;

use App\Support\ApiFormat as F;
use App\Support\GymFacts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.7 GymSummary (search list, favourites). Expects `services.priceTiers` loaded.
 * The controller passes the viewer's favourite ids in the request attributes.
 */
class GymResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $distance = $this->distance_km ?? null;

        return [
            'id'            => $this->id,
            'name'          => $this->translated('name'),
            'rating'        => round((float) $this->rating_avg, 1),
            'review_count'  => (int) $this->rating_count,
            'area_name'     => $this->region?->translated('name') ?? '',
            'distance_km'   => $distance !== null ? round((float) $distance, 1) : null,
            'equipment'     => array_values($this->equipment ?? []),
            'from_price'    => GymFacts::fromPrice($this->resource),
            'is_negotiable' => GymFacts::isNegotiable($this->resource),
            'is_open_now'   => GymFacts::isOpenNow($this->resource),
            'is_favourite'  => in_array($this->id, $request->attributes->get('favourite_gym_ids', [])),
            'thumbnail'     => F::url($this->cover ?? $this->images()->value('path') ?? $this->logo),
            // the card's cover opens a photo viewer when there's more than one
            'photos'        => $this->images->map(fn ($i) => F::url($i->path))->filter()->values()->all(),
        ];
    }
}
