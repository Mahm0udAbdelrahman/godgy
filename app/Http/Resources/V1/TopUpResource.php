<?php

namespace App\Http\Resources\V1;

use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §7.11 TopUpRequest.
 */
class TopUpResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'package_id'  => $this->topup_package_id,
            'amount'      => F::money($this->amount),
            'method'      => $this->method->value,
            'status'      => $this->status->value,
            'reference'   => (string) $this->transfer_reference,
            'receipt_url' => F::url($this->receipt),
            'created_at'  => F::timestamp($this->created_at),
        ];
    }
}
