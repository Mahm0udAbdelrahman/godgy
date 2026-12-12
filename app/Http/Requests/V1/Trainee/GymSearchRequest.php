<?php

namespace App\Http\Requests\V1\Trainee;

use App\Enums\EquipmentEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GymSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q'              => ['nullable', 'string', 'max:100'],
            'governorate_id' => ['nullable', 'integer'],
            'area_id'        => ['nullable', 'integer'],
            'lat'            => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng'            => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'equipment'      => ['nullable', 'array'],
            'equipment.*'    => [Rule::in(EquipmentEnum::values())],
            'negotiable'     => ['nullable', 'in:true,false,1,0'],
            'min_price'      => ['nullable', 'integer', 'min:0'],
            'max_price'      => ['nullable', 'integer', 'min:0'],
            'min_rating'     => ['nullable', 'numeric', 'between:0,5'],
            'sort'           => ['nullable', 'in:nearest,rating,price_low,price_high'],
            'page'           => ['nullable', 'integer', 'min:1'],
            'per_page'       => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
