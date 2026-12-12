<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Gym;
use App\Models\GymBlock;
use App\Models\User;

/**
 * Shared business guards for gym operations.
 */
class GymRules
{
    public function __construct(private SettingService $settings) {}

    /**
     * A feature (freeze / negotiation / sale) works only when the admin switch
     * AND the gym owner switch are both on.
     */
    public function featureEnabled(Gym $gym, string $feature): bool
    {
        return $this->settings->get("feature_{$feature}_enabled") && $gym->{"{$feature}_enabled"};
    }

    public function assertFeature(Gym $gym, string $feature): void
    {
        if (! $this->featureEnabled($gym, $feature)) {
            throw new BusinessException(__("This gym doesn't offer this right now."));
        }
    }

    /**
     * A gym that blocked the trainee from its Orders tab takes no bookings or offers from them.
     */
    public function assertNotBlocked(Gym $gym, User $trainee): void
    {
        if (GymBlock::exists($gym->id, $trainee->id)) {
            throw BusinessException::forbidden(__("This gym can't take bookings from you."));
        }
    }

    /**
     * Trainees can only book / subscribe in approved, open gyms.
     */
    public function assertAcceptsTrainees(Gym $gym): void
    {
        if (! $gym->isApproved() || ! Gym::visible()->whereKey($gym->id)->exists()) {
            throw BusinessException::notFound(__('Gym not found.'));
        }

        if (! $gym->is_open) {
            throw new BusinessException(__('This gym is closed right now.'));
        }
    }

    /**
     * The owner must have enough credit to cover the commission of a new operation.
     */
    public function assertCanCoverCommission(Gym $gym, float $commission): void
    {
        if ($commission > 0 && ! app(WalletService::class)->hasEnough($gym->owner, $commission)) {
            throw new BusinessException(__("This gym can't take new bookings right now."));
        }
    }
}
