<?php

namespace App\Http\Requests\V1\Owner;

use App\Enums\GymStaffRoleEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /owner/gyms/{gym}/staff. Owner only. Duplicate phone → 409 (service).
 */
class StaffRequest extends FormRequest
{
    use AuthorizesGymPermission;

    public const PERMISSION = null;
    public const OWNER_ONLY = true;

    public function rules(): array
    {
        return [
            'name'          => ['required', 'string', 'min:3', 'max:120'],
            'phone'         => ['required', 'string', 'regex:/^\+?\d{10,15}$/'],
            'email'         => ['sometimes', 'nullable', 'email', 'unique:users,email'],
            'branch_id'     => ['required', 'integer'],
            'role'          => ['required', Rule::in(GymStaffRoleEnum::values())],
            'permissions'   => ['sometimes', 'array'],
            'permissions.*' => ['string'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.*'      => __('Enter the full name (3 letters at least).'),
            'phone.*'     => __('Enter a phone number of 10 digits at least.'),
            'branch_id.*' => __('Pick a branch of this gym.'),
        ];
    }
}
