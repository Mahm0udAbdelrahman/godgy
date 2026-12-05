<?php

namespace App\Http\Resources\V1;

use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §7.11 CreditPackage.
 */
class CreditPackageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->translated('name'),
            'amount'      => F::money($this->price),
            'description' => (string) $this->translated('description'),
            'is_popular'  => (bool) $this->is_recommended,
        ];
    }
}
