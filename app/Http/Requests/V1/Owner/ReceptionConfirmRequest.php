<?php

namespace App\Http\Requests\V1\Owner;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /owner/reception/{booking}/confirm.
 */
class ReceptionConfirmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'gym_id'          => ['required', 'integer'],
            'branch_id'       => ['sometimes', 'nullable', 'integer'],
            'amount_received' => ['required', 'integer'],
            'add_on_ids'      => ['sometimes', 'array'],
            'add_on_ids.*'    => ['integer'],
        ];
    }
}
