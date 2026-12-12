<?php

namespace App\Http\Requests\V1\Trainee;

use Illuminate\Foundation\Http\FormRequest;

class FreezeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'days'      => ['required', 'integer', 'between:1,30'],
            'starts_at' => ['required', 'date'],
        ];
    }
}
