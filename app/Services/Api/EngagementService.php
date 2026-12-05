<?php

namespace App\Services\Api;

use App\Models\Favorite;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Favourites and reports on gyms and marketing ads. Both are idempotent.
 */
class EngagementService
{
    public function favourite(User $user, Model $item, bool $on): void
    {
        $keys = ['user_id' => $user->id, 'favoritable_type' => $item->getMorphClass(), 'favoritable_id' => $item->getKey()];

        $on ? Favorite::firstOrCreate($keys) : Favorite::where($keys)->delete();
    }

    public function isFavourite(?User $user, Model $item): bool
    {
        return $user && Favorite::where('user_id', $user->id)
            ->where('favoritable_type', $item->getMorphClass())
            ->where('favoritable_id', $item->getKey())
            ->exists();
    }

    /**
     * Ids of the given type the user favourited (to fill is_favourite in lists without N+1).
     */
    public function favouriteIds(?User $user, string $type): array
    {
        return $user ? Favorite::where('user_id', $user->id)->where('favoritable_type', $type)->pluck('favoritable_id')->all() : [];
    }

    public function report(User $user, Model $item, ?string $reason): void
    {
        Report::firstOrCreate(
            ['user_id' => $user->id, 'reportable_type' => $item->getMorphClass(), 'reportable_id' => $item->getKey()],
            ['reason' => $reason ?: 'other']
        );
    }
}
