<?php

namespace App\Http\Requests\V1\Trainee;

use App\Enums\PriceTierEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'gym_id'     => ['required', 'integer'],
            'service_id' => ['required', 'integer'],
            'date'       => ['required', 'date_format:Y-m-d'],
            'window'     => ['required', Rule::in(PriceTierEnum::values())],
            'offer_id'   => ['nullable', 'integer'],
        ];
    }
}
