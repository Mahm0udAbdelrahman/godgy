<?php

namespace App\Http\Resources\V1;

use App\Services\Gym\StaffService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §7.10 StaffMember.
 */
class StaffMemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return StaffService::member($this->resource);
    }
}
