<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Models\Gym;
use App\Services\Gym\GymAccess;
use App\Traits\ApiV1Response;

/**
 * Base for /owner/* endpoints: owners act on the gyms they own, staff on the gyms they
 * work at and only with the needed permission (contract §6).
 */
abstract class OwnerController extends Controller
{
    use ApiV1Response;

    protected function authorizeGym(Gym $gym, ?string $permission = null): void
    {
        app(GymAccess::class)->authorize(request()->user(), $gym, $permission);
    }

    protected function authorizeOwner(Gym $gym): void
    {
        app(GymAccess::class)->authorize(request()->user(), $gym, null, true);
    }

    /**
     * The gym named by gym_id in the query or body (required).
     */
    protected function gymFromRequest(?string $permission = null): Gym
    {
        return app(GymAccess::class)->fromId(request()->user(), request()->input('gym_id'), $permission);
    }
}
