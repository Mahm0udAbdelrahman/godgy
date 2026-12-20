<?php

namespace App\Http\Resources\V1;

use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Contract §3.10 GymReview (gym page Reviews tab) and §7.14 OwnerReview (adds service_name).
 * Trainees see the author as "Nour A."; the owner sees the full name.
 */
class GymReviewResource extends JsonResource
{
    public bool $forOwner = false;

    public static function forOwner($resource): static
    {
        $r = new static($resource);
        $r->forOwner = true;

        return $r;
    }

    public function toArray(Request $request): array
    {
        $name = (string) $this->trainee?->name;
        $parts = preg_split('/\s+/u', trim($name));
        $short = count($parts) > 1 ? $parts[0] . ' ' . Str::upper(mb_substr($parts[1], 0, 1)) . '.' : $name;

        $data = [
            'id'          => $this->id,
            'author_name' => $this->forOwner ? $name : $short,
            'stars'       => max(0, min(5, (int) $this->stars)),
            'tags'        => array_values($this->tags ?? []),
            'comment'     => \App\Services\RatingService::comment($this->comment),
            'created_at'  => F::timestamp($this->created_at),
        ];

        if ($this->forOwner) {
            $data['service_name'] = $this->booking?->gymService?->displayName();
        }

        return $data;
    }
}
