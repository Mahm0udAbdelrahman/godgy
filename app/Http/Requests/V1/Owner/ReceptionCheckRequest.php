<?php

namespace App\Http\Requests\V1\Owner;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * POST /owner/reception/check: gym_id, branch_id?, exactly one of code / qr.
 */
class ReceptionCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'gym_id'    => ['required', 'integer'],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'code'      => ['sometimes', 'nullable', 'string', 'max:40'],
            'qr'        => ['sometimes', 'nullable', 'string', 'max:300'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if (trim((string) $this->input('code')) === '' && trim((string) $this->input('qr')) === '') {
                $v->errors()->add('code', __('Scan the QR code or type the booking code.'));
            }
        }];
    }
}
