<?php

namespace App\Http\Resources\V1;

use App\Enums\MarketingAdStatusEnum;
use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.20 / §7.13 MarketingAd.
 */
class MarketingAdResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $images = $this->images ?: array_filter([$this->image]);

        return [
            'id'               => $this->id,
            'title'            => $this->title,
            'description'      => (string) $this->description,
            'price'            => (int) $this->price,
            'category'         => $this->category->value,
            'images'           => array_values(array_map(fn ($p) => F::url($p), $images)),
            'status'           => $this->status === MarketingAdStatusEnum::EXPIRED ? MarketingAdStatusEnum::PUBLISHED->value : $this->status->value,
            'posting_fee'      => F::money($this->fee),
            'advertiser_phone' => (string) ($this->contact_phone ?? $this->user?->phone),
            'is_favourite'     => in_array($this->id, $request->attributes->get('favourite_ad_ids', [])),
            'is_mine'          => $request->user()?->id === $this->user_id,
            'created_at'       => F::timestamp($this->created_at),
            'seller_name'      => (string) ($this->seller_name ?: $this->user?->name),
            'seller_role'      => $this->user?->isTrainee() ? 'trainee' : 'owner',
            'area_name'        => $this->areaName(),
            'duration_days'    => (int) ($this->duration_days ?: 1),
            'day_price'        => $this->day_price !== null
                ? F::money($this->day_price)
                : (int) round((float) $this->fee / max(1, (int) $this->duration_days)),
        ];
    }

    /**
     * Where the advertiser is: their own area, else (owner / staff) their gym's area.
     */
    private function areaName(): ?string
    {
        $user = $this->user;
        if (! $user) {
            return null;
        }
        if ($user->region) {
            return $user->region->translated('name');
        }
        $gym = $user->isGymOwner() ? $user->ownedGyms->first() : $user->staffMemberships->first()?->gym;

        return $gym?->region?->translated('name');
    }
}
