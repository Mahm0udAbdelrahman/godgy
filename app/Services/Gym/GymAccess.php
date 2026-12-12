<?php

namespace App\Services\Gym;

use App\Exceptions\BusinessException;
use App\Models\Gym;
use App\Models\User;

/**
 * Owner / staff access to a gym (contract §6): a gym the account doesn't work on is
 * "not found" (404); a missing staff permission or an owner-only action is 403.
 */
class GymAccess
{
    public function authorize(User $user, ?Gym $gym, ?string $permission = null, bool $ownerOnly = false): void
    {
        if (! $gym) {
            return;
        }

        $user->loadMissing('staffMemberships');
        $isOwner = $gym->owner_id === $user->id;

        if (! $isOwner && ! $user->membershipIn($gym)) {
            throw BusinessException::notFound(__('Gym not found.'));
        }
        if ($ownerOnly && ! $isOwner) {
            throw BusinessException::forbidden(__('Only the gym owner can do this.'));
        }
        if ($permission && ! $user->canInGym($gym, $permission)) {
            throw BusinessException::forbidden(__("You don't have permission for this."));
        }
    }

    /**
     * The gym named by ?gym_id= / body gym_id (required), checked for access.
     */
    public function fromId(User $user, mixed $id, ?string $permission = null): Gym
    {
        $gym = $id ? Gym::find((int) $id) : null;
        if (! $gym) {
            throw BusinessException::notFound(__('Gym not found.'));
        }
        $this->authorize($user, $gym, $permission);

        return $gym;
    }
}
