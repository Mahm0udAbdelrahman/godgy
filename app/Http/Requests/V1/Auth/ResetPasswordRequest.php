<?php

namespace App\Http\Requests\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email'       => ['required', 'email'],
            'code'        => ['required', 'string', 'max:10'],
            'reset_token' => ['required', 'string', 'max:100'],
            'password'    => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }
}
