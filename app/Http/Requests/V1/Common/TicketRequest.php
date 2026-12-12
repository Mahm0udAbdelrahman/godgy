<?php

namespace App\Http\Requests\V1\Common;

use Illuminate\Foundation\Http\FormRequest;

class TicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'subject'    => [$this->route('ticket') ? 'nullable' : 'required', 'string', 'max:255'],
            'message'    => ['required', 'string', 'max:5000'],
            'attachment' => ['nullable', 'image', 'max:5120'],
        ];
    }
}
