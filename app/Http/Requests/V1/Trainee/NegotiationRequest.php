<?php

namespace App\Http\Requests\V1\Trainee;

use App\Enums\PriceTierEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NegotiationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'gym_id'        => ['required', 'integer'],
            'service_id'    => ['required', 'integer'],
            'window'        => ['required', Rule::in(PriceTierEnum::values())],
            // a visit's day (today or tomorrow); a plan is bought on any day and ignores it
            'date'          => ['nullable', 'date_format:Y-m-d'],
            'offered_price' => ['required', 'integer'],
        ];
    }
}
