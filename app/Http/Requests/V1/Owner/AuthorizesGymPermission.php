<?php

namespace App\Http\Requests\V1\Owner;

use App\Models\Gym;
use App\Services\Gym\GymAccess;

/**
 * Owner form requests: checks gym access (404), owner-only actions and the staff permission
 * (403) before validating. Classes define PERMISSION (null = none) and may define OWNER_ONLY.
 */
trait AuthorizesGymPermission
{
    public function authorize(): bool
    {
        $ownerOnly = defined(static::class . '::OWNER_ONLY') && constant(static::class . '::OWNER_ONLY');
        app(GymAccess::class)->authorize($this->user(), $this->targetGym(), static::PERMISSION, $ownerOnly);

        return true;
    }

    protected function targetGym(): ?Gym
    {
        $gym = $this->route('gym');
        if ($gym instanceof Gym) {
            return $gym;
        }

        foreach (['service', 'staff', 'offer'] as $param) {
            if ($model = $this->route($param)) {
                return $model->gym;
            }
        }

        return null;
    }
}
