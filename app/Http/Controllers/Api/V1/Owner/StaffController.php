<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Enums\GymStaffRoleEnum;
use App\Exceptions\BusinessException;
use App\Http\Requests\V1\Owner\StaffPermissionsRequest;
use App\Http\Requests\V1\Owner\StaffRequest;
use App\Models\Gym;
use App\Models\GymStaff;
use App\Services\Gym\StaffService;
use Illuminate\Http\Request;

/**
 * Staff and role permissions (§8.7) — owner only.
 */
class StaffController extends OwnerController
{
    public function __construct(private StaffService $staff) {}

    public function index(Request $request, Gym $gym)
    {
        $this->authorizeOwner($gym);
        $members = $gym->staff()->with(['user', 'branch', 'gym'])
            ->when($request->integer('branch_id'), fn ($q, $v) => $q->where('branch_id', $v))
            ->oldest('id')->get();

        return $this->data($members->map(fn (GymStaff $m) => StaffService::member($m))->values());
    }

    public function store(StaffRequest $request, Gym $gym)
    {
        $member = $this->staff->create($gym, $request->validated());
        $first  = strtok(trim($member->user->name), ' ');

        return $this->data(StaffService::member($member), __('Added — :name gets a sign-in code by SMS.', ['name' => $first]), 201);
    }

    public function permissions(StaffPermissionsRequest $request, GymStaff $staff)
    {
        return $this->data(StaffService::member($this->staff->setPermissions($staff, $request->input('permissions', []))), __('Saved.'));
    }

    public function destroy(GymStaff $staff)
    {
        $this->authorizeOwner($staff->gym);
        $name = (string) $staff->user?->name;
        $this->staff->delete($staff);

        return $this->message(__(':name was removed.', ['name' => $name]));
    }

    public function rolePermissions(Gym $gym, string $role)
    {
        $this->authorizeOwner($gym);
        $role = $this->role($role);

        return $this->data(['role' => $role->value, 'permissions' => $gym->rolePermissions($role)]);
    }

    public function updateRolePermissions(StaffPermissionsRequest $request, Gym $gym, string $role)
    {
        return $this->data($this->staff->setRolePermissions($gym, $this->role($role), $request->input('permissions', [])), __('Saved.'));
    }

    private function role(string $role): GymStaffRoleEnum
    {
        return GymStaffRoleEnum::tryFrom($role) ?? throw BusinessException::notFound(__('Unknown role.'));
    }
}
