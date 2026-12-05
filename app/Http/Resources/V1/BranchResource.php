<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §7.2 Branch: {id, name, is_main}, plus staff_count when `staff_count` was loaded (withCount).
 */
class BranchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = [
            'id'      => $this->id,
            'name'    => $this->name,
            'is_main' => (bool) $this->is_main,
        ];

        if (isset($this->staff_count)) {
            $data['staff_count'] = (int) $this->staff_count;
        }

        return $data;
    }
}
