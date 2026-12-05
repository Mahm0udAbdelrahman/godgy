<?php

namespace App\Http\Requests\V1\Owner;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /owner/reception/{booking}/rating. Unknown tags are dropped by the service.
 */
class TraineeRatingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'gym_id' => ['required', 'integer'],
            'stars'  => ['required', 'integer', 'between:1,5'],
            'tags'   => ['sometimes', 'array'],
            'tags.*' => ['string'],
            'notes'  => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'stars.*' => __('Pick from 1 to 5 stars.'),
            'notes.*' => __('Notes can be up to 500 characters.'),
        ];
    }
}
