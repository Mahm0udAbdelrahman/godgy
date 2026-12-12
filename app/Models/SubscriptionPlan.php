<?php

namespace App\Models;

use App\Enums\ServiceKindEnum;
use App\Enums\SubscriptionTypeEnum;
use Illuminate\Database\Eloquent\Builder;

/**
 * Monthly / quarterly gym services (rows of gym_services with a subscription kind).
 */
class SubscriptionPlan extends GymService
{
    protected static function booted(): void
    {
        static::addGlobalScope('subscription', fn (Builder $q) => $q->whereIn('kind', ServiceKindEnum::subscriptionValues()));
    }

    public function getTypeAttribute(): SubscriptionTypeEnum
    {
        return SubscriptionTypeEnum::from($this->kind->value);
    }
}
