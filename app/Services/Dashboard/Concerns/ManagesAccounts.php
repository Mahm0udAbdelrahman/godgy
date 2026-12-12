<?php

namespace App\Services\Dashboard\Concerns;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Keeps each dashboard account screen (admins, trainees, gym owners) on its own kind of
 * account: an id from another kind is a 404, so a permission on one screen can never
 * read, edit or delete accounts that belong to another.
 */
trait ManagesAccounts
{
    /** The accounts this screen manages. */
    abstract protected function accounts(): Builder;

    public function find($id): User
    {
        return $this->accounts()->findOrFail($id);
    }

    public function destroy($id): User
    {
        $user = $this->find($id);
        $this->deleteAccount($user);

        return $user;
    }

    /**
     * Ids outside this screen's accounts are ignored. Returns how many were deleted.
     */
    public function bulkDelete(array $ids): int
    {
        $users = $this->accounts()->whereKey($ids)->get();

        DB::transaction(fn () => $users->each(fn (User $user) => $this->deleteAccount($user)));

        return $users->count();
    }

    protected function deleteAccount(User $user): void
    {
        $user->tokens()->delete();
        $user->syncRoles([]);
        AuditLogger::log('user_deleted', $user, ['name' => $user->name, 'email' => $user->email, 'type' => $user->type?->value]);
        $user->delete();
    }
}
