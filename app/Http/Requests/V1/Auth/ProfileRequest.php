<?php

namespace App\Http\Requests\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->user()->id;

        return [
            'full_name'      => ['sometimes', 'string', 'min:3', 'max:120'],
            'email'          => ['sometimes', 'email:rfc', Rule::unique('users', 'email')->ignore($id)],
            'phone'          => ['sometimes', 'regex:/^\+201[0125][0-9]{8}$/', Rule::unique('users', 'phone')->ignore($id)],
            'governorate_id' => ['sometimes', 'nullable', 'exists:cities,id'],
            'area_id'        => ['sometimes', 'nullable', Rule::exists('regions', 'id')->where('city_id', $this->input('governorate_id', $this->user()->city_id))],
            'height_cm'      => ['sometimes', 'nullable', 'integer', 'between:80,260'],
            'weight_kg'      => ['sometimes', 'nullable', 'numeric', 'between:20,400'],
            'avatar'         => ['sometimes', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
        ];
    }
}
