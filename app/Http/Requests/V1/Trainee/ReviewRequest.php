<?php

namespace App\Http\Requests\V1\Trainee;

use App\Enums\ReviewTagEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'stars'   => ['required', 'integer', 'between:1,5'],
            'tags'    => ['sometimes', 'array'],
            'tags.*'  => ['string'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
