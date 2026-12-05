<?php

namespace App\Http\Resources\V1;

use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.19 Review (my ratings, rate-visit answer). Expects gym and booking.gymService loaded.
 */
class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'booking_id'   => $this->booking_id,
            'gym_name'     => $this->gym?->translated('name'),
            'service_name' => $this->booking?->gymOffer?->title ?? $this->booking?->gymService?->displayName(),
            'date'         => F::date($this->booking?->booking_date),
            'stars'        => (int) $this->stars,
            'tags'         => array_values($this->tags ?? []),
            'comment'      => $this->comment,
            'created_at'   => F::timestamp($this->created_at),
        ];
    }
}
