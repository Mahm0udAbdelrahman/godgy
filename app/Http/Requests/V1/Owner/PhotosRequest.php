<?php

namespace App\Http\Requests\V1\Owner;

use Illuminate\Foundation\Http\FormRequest;

/**
 * multipart images[] for POST /owner/gyms/{gym}/photos. Owner only. The 12-photo cap is checked by the service.
 */
class PhotosRequest extends FormRequest
{
    use AuthorizesGymPermission;

    public const PERMISSION = null;
    public const OWNER_ONLY = true;

    public function rules(): array
    {
        return [
            'images'   => ['required', 'array', 'min:1'],
            'images.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ];
    }

    public function messages(): array
    {
        return [
            'images.required' => __('Pick at least one photo.'),
            'images.min'      => __('Pick at least one photo.'),
        ];
    }
}
