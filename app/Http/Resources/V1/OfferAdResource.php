<?php

namespace App\Http\Resources\V1;

use App\Support\ApiFormat as F;
use App\Support\GymFacts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.11 OfferAd (Today's offers, trainee side) — also the gym page's `offers`.
 */
class OfferAdResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'gym_id'         => $this->gym_id,
            'gym_name'       => $this->gym?->translated('name'),
            'area_name'      => $this->gym?->region?->translated('name'),
            'title'          => $this->title,
            'body'           => $this->description,
            'service_names'  => $this->services->map->displayName()->values()->all(),
            'service_kinds'  => $this->services->map(fn ($s) => $s->kind?->value)->filter()->values()->all(),
            'bundle_price'   => F::money($this->price),
            'original_price' => GymFacts::offerRegularPrice($this->services),
            'ends_at'        => F::timestamp($this->valid_until ?? $this->ends_on?->copy()->endOfDay()),
            'image'          => F::url($this->image ?? $this->gym?->cover),
        ];
    }
}
