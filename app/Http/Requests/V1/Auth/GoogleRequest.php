<?php

namespace App\Http\Requests\V1\Auth;

use App\Services\Api\LoginService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GoogleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_token' => ['required', 'string'],
            'role'     => ['sometimes', 'nullable', Rule::in(LoginService::publicRoles())],
        ];
    }
}
