<?php

namespace App\Services\Gym;

use App\Enums\GymStaffRoleEnum;
use App\Enums\StaffPermissionEnum;
use App\Enums\UserTypeEnum;
use App\Exceptions\BusinessException;
use App\Models\Gym;
use App\Models\GymStaff;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;

/**
 * Gym staff (reception, manager) — owner only (contract §7.10, §8.7). Each member has a
 * permission set; when the add form sends none the role's default set at this gym is used.
 * Staff sign in with a phone OTP.
 */
class StaffService
{
    public function create(Gym $gym, array $data): GymStaff
    {
        if (! $gym->branches()->whereKey($data['branch_id'])->exists()) {
            throw BusinessException::field('branch_id', __('Pick a branch of this gym.'));
        }
        if (User::withTrashed()->where('phone', $data['phone'])->exists()) {
            throw new BusinessException(__('Someone on your staff already has this number.'));
        }

        return DB::transaction(function () use ($gym, $data) {
            $user = User::create([
                'name'              => trim($data['name']),
                'email'             => $data['email'] ?? null,
                'phone'             => $data['phone'],
                'type'              => UserTypeEnum::STAFF,
                'phone_verified_at' => now(),
            ]);

            $role  = GymStaffRoleEnum::from($data['role']);
            $staff = $gym->staff()->create([
                'user_id'     => $user->id,
                'branch_id'   => $data['branch_id'],
                'role'        => $role,
                'permissions' => array_key_exists('permissions', $data)
                    ? StaffPermissionEnum::filter($data['permissions'] ?? [])
                    : $gym->rolePermissions($role),
            ]);

            AuditLogger::log('gym_staff_created', $staff, [], ['role' => $role->value]);

            return $staff->load(['user', 'branch', 'gym']);
        });
    }

    public function setPermissions(GymStaff $staff, array $permissions): GymStaff
    {
        $old = $staff->permissions;
        $staff->update(['permissions' => StaffPermissionEnum::filter($permissions)]);
        AuditLogger::log('gym_staff_permissions_updated', $staff, ['permissions' => $old], ['permissions' => $staff->permissions]);
        self::notifyPermissions($staff->gym, collect([$staff->user]));

        return $staff->load(['user', 'branch', 'gym']);
    }

    /**
     * Saves a role's default set at the gym and applies it to every member with that role.
     */
    public function setRolePermissions(Gym $gym, GymStaffRoleEnum $role, array $permissions): array
    {
        $permissions = StaffPermissionEnum::filter($permissions);

        DB::transaction(function () use ($gym, $role, $permissions) {
            $gym->update(['role_permissions' => array_merge($gym->role_permissions ?? [], [$role->value => $permissions])]);
            $gym->staff()->where('role', $role)->update(['permissions' => json_encode($permissions)]);
        });
        AuditLogger::log('gym_role_permissions_updated', $gym, [], [$role->value => $permissions]);
        self::notifyPermissions($gym, $gym->staff()->where('role', $role)->where('is_active', true)->with('user')->get()->pluck('user'));

        return ['role' => $role->value, 'permissions' => $permissions];
    }

    public function delete(GymStaff $staff): void
    {
        // sent now: the member's sessions and phones are dropped below
        Notifier::users($staff->user, 'staff_removed', ['gym' => Notifier::name($staff->gym)],
            ['subject' => $staff, 'gym' => $staff->gym, 'sync' => true]);

        DB::transaction(function () use ($staff) {
            AuditLogger::log('gym_staff_deleted', $staff);
            $user = $staff->user;
            $staff->delete();
            $user->tokens()->delete();
            $user->deviceTokens()->delete();
            $user->update(['email' => $user->email ? "deleted_{$user->id}_" . $user->email : null, 'phone' => null, 'is_active' => false]);
            $user->delete();
        });
    }

    /**
     * The members' app refetches /me on the silent `session_refresh` flag.
     */
    private static function notifyPermissions(Gym $gym, $users): void
    {
        Notifier::users($users, 'staff_permissions_changed', [
            'owner' => (string) $gym->owner?->name,
            'gym'   => Notifier::name($gym),
        ], ['gym' => $gym, 'suffix' => (string) now()->timestamp, 'data' => ['session_refresh' => 1]]);
    }

    /**
     * StaffMember.
     */
    public static function member(GymStaff $staff): array
    {
        $staff->loadMissing(['user', 'branch', 'gym']);

        return [
            'id'          => $staff->id,
            'name'        => (string) $staff->user?->name,
            'phone'       => (string) $staff->user?->phone,
            'email'       => $staff->user?->email,
            'branch_id'   => $staff->branch_id,
            'branch_name' => (string) $staff->branch?->name,
            'role'        => $staff->role->value,
            'permissions' => $staff->effectivePermissions(),
        ];
    }
}
