<?php

namespace App\Http\Requests\V1\Owner;

use App\Enums\TransferMethodEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * multipart POST /owner/top-ups: package_id, method, reference, file receipt.
 */
class TopUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'package_id' => ['required', 'integer'],
            'method'     => ['required', Rule::in(TransferMethodEnum::values())],
            'reference'  => ['required', 'string', 'min:4', 'max:100'],
            'receipt'    => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ];
    }

    public function messages(): array
    {
        return [
            'package_id.*' => __('Pick a package.'),
            'method.*'     => __('Pick Vodafone Cash or InstaPay.'),
            'reference.*'  => __("Enter the transfer's reference number."),
            'receipt.*'    => __('Add a photo of the transfer receipt.'),
        ];
    }
}
