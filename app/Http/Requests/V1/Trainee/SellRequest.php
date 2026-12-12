<?php

namespace App\Http\Requests\V1\Trainee;

use Illuminate\Foundation\Http\FormRequest;

class SellRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'asking_price' => ['required', 'integer'],
        ];
    }
}
