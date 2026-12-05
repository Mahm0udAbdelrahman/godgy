<?php

namespace App\Models;

use App\Enums\GymStaffRoleEnum;
use Illuminate\Database\Eloquent\Model;

class GymStaff extends Model
{
    protected $table = 'gym_staff';

    protected $fillable = ['gym_id', 'user_id', 'branch_id', 'role', 'permissions', 'is_active'];

    protected $casts = [
        'role' => GymStaffRoleEnum::class,
        'is_active' => 'boolean',
        'permissions' => 'array',
    ];

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The member's own set (the owner edits it per member or per role); the role default when never set.
     */
    public function effectivePermissions(): array
    {
        return \App\Enums\StaffPermissionEnum::filter($this->permissions ?? $this->gym->rolePermissions($this->role));
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->effectivePermissions(), true);
    }

    public function branch()
    {
        return $this->belongsTo(GymBranch::class, 'branch_id');
    }
}
