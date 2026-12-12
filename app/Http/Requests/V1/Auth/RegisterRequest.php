<?php

namespace App\Http\Requests\V1\Auth;

use App\Services\Api\LoginService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:3', 'max:120'],
            'email'     => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'phone'     => ['required', 'regex:/^\+201[0125][0-9]{8}$/', 'unique:users,phone'],
            'password'  => ['required', 'string', 'min:8', 'confirmed'],
            'role'      => ['required', Rule::in(LoginService::publicRoles())],
        ];
    }
}
