<?php

namespace App\Http\Resources\V1;

use App\Services\Api\BookingService;
use App\Support\ApiFormat as F;
use App\Support\GymFacts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.9 GymService (trainee side). The owner's hidden minimum is never sent here.
 * Capacity is per service per day: `spots_left_today` = daily_capacity − today's bookings.
 */
class GymServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isPlan = $this->isSubscription();

        return [
            'id'               => $this->id,
            'name'             => $this->displayName(),
            'kind'             => $this->kind->value,
            'windows'          => GymFacts::windows($this->resource),
            'daily_capacity'   => $this->max_attendance,
            'spots_left_today' => ! $isPlan && $this->max_attendance
                ? max(0, $this->max_attendance - app(BookingService::class)->bookedOn($this->resource, GymFacts::today()))
                : null,
            'duration_days'    => $isPlan ? $this->duration_days : null,
            'is_negotiable'    => GymFacts::serviceNegotiable($this->resource),
        ];
    }
}
