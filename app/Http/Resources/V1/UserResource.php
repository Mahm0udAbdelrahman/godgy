<?php

namespace App\Http\Resources\V1;

use App\Enums\StaffPermissionEnum;
use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.1 User — returned by /me and inside every {token, user}.
 */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $memberships = $this->isStaff() ? $this->staffMemberships->where('is_active', true)->values() : collect();

        return [
            'id'          => $this->id,
            'role'        => $this->type?->value,
            'full_name'   => $this->name,
            'email'       => $this->email,
            'phone'       => $this->phone,
            'avatar'      => F::url($this->image),
            'height_cm'   => $this->height !== null ? (int) $this->height : null,
            'weight_kg'   => $this->weight !== null ? (int) round((float) $this->weight) : null,
            // where the trainee lives (Edit profile) — Home opens on it
            'governorate_id'   => $this->city_id,
            'governorate_name' => $this->city?->translated('name'),
            'area_id'          => $this->region_id,
            'area_name'        => $this->region?->translated('name'),
            'permissions' => match (true) {
                $this->isGymOwner() => StaffPermissionEnum::values(),
                $this->isStaff()    => StaffPermissionEnum::filter($memberships->first()?->effectivePermissions() ?? []),
                default             => [],
            },
            'gym_ids'     => match (true) {
                $this->isGymOwner() => $this->ownedGyms()->orderBy('id')->pluck('id')->all(),
                $this->isStaff()    => $memberships->pluck('gym_id')->all(),
                default             => [],
            },
        ];
    }
}
