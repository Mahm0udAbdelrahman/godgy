<?php

namespace App\Http\Requests\V1\Owner;

use App\Enums\EquipmentEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Body of POST /owner/gyms and PUT /owner/gyms/{gym} (GymDetailsInput). Owner only.
 */
class GymRequest extends FormRequest
{
    use AuthorizesGymPermission;

    public const PERMISSION = null;
    public const OWNER_ONLY = true;

    public function rules(): array
    {
        return [
            'name'           => ['required', 'string', 'min:2', 'max:120'],
            'branch_name'    => ['sometimes', 'nullable', 'string', 'max:120'],
            'governorate_id' => ['required', 'integer', 'exists:cities,id'],
            'area_id'        => ['required', 'integer', Rule::exists('regions', 'id')->where('city_id', $this->input('governorate_id'))],
            'address'        => ['required', 'string', 'max:500'],
            'opens_at'       => ['sometimes', 'nullable', 'date_format:H:i'],
            'closes_at'      => ['sometimes', 'nullable', 'date_format:H:i'],
            'equipment'      => ['sometimes', 'array'],
            'equipment.*'    => [Rule::in(EquipmentEnum::values())],
            'lat'            => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'lng'            => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
        ];
    }

    public function messages(): array
    {
        return ['area_id.exists' => __('Pick an area of this governorate.')];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($this->filled('opens_at') && $this->input('opens_at') === $this->input('closes_at')) {
                $v->errors()->add('closes_at', __('The closing time must differ from the opening time.'));
            }
        }];
    }
}
