<?php

namespace App\Http\Requests\V1\Owner;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The full permission set (unknown strings are dropped). Owner only.
 */
class StaffPermissionsRequest extends FormRequest
{
    use AuthorizesGymPermission;

    public const PERMISSION = null;
    public const OWNER_ONLY = true;

    public function rules(): array
    {
        return [
            'permissions'   => ['present', 'array'],
            'permissions.*' => ['string'],
        ];
    }

    protected function failedAuthorization()
    {
        throw \App\Exceptions\BusinessException::forbidden(__('Only the gym owner can change roles.'));
    }
}
