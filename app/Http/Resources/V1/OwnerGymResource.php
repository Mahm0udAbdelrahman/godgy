<?php

namespace App\Http\Resources\V1;

use App\Enums\GymStatusEnum;
use App\Support\ApiFormat as F;
use App\Support\GymFacts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §7.1 OwnerGym. Expects region, branches, images and services.service/priceTiers loaded.
 */
class OwnerGymResource extends JsonResource
{
    public static function relations(): array
    {
        return ['region', 'branches', 'images', 'services' => fn ($q) => $q->where('is_active', true)->with(['service', 'priceTiers'])];
    }

    public function toArray(Request $request): array
    {
        $main = $this->branches->firstWhere('is_main', true) ?? $this->branches->first();

        return [
            'id'               => $this->id,
            'name'             => $this->translated('name'),
            'governorate_id'   => $this->city_id,
            'area_id'          => $this->region_id,
            'area_name'        => (string) $this->region?->translated('name'),
            'equipment'        => array_values(array_unique($this->equipment ?? [])),
            'photos'           => $this->images->map(fn ($i) => ['id' => $i->id, 'url' => F::url($i->path)])->values()->all(),
            'approval_status'  => match ($this->status) {
                GymStatusEnum::SUSPENDED => GymStatusEnum::REJECTED->value,
                default                  => $this->status->value,
            },
            'rejection_reason' => $this->rejection_reason,
            'is_open'          => (bool) $this->is_open,
            'branches'         => BranchResource::collection($this->branches->sortByDesc('is_main')->values())->resolve($request),
            'branch_name'      => (string) $main?->name,
            'address'          => (string) $this->address,
            'opens_at'         => F::time($this->opens_at),
            'closes_at'        => F::time($this->closes_at),
            'services'         => $this->services->map(fn ($s) => [
                'template'            => $s->service?->key,
                'name'                => $s->displayName(),
                'kind'                => $s->kind->value,
                'description'         => $s->description,
                'icon'                => $s->service?->icon,
                'windows'             => array_map(fn ($w) => $w + ['max_attendance' => (int) $s->max_attendance], GymFacts::windows($s)),
                'negotiation_enabled' => (bool) $s->negotiation_enabled,
                'min_accepted_price'  => F::money($s->min_accepted_price),
            ])->values()->all(),
            'submitted_at'     => F::timestamp($this->submitted_at),
        ];
    }
}
