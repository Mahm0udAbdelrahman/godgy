<?php

namespace App\Http\Requests\V1\Owner;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /owner/gyms/{gym}/offers (bundle offer).
 */
class OfferRequest extends FormRequest
{
    use AuthorizesGymPermission;

    public const PERMISSION = 'switches_ads';

    public function rules(): array
    {
        return [
            'service_ids'      => ['required', 'array', 'size:3'],
            'service_ids.*'    => ['integer', 'distinct'],
            'bundle_price'     => ['required', 'integer', 'min:1'],
            'reach'            => ['required', 'in:area,governorate'],
            'booking_method'   => ['sometimes', 'in:app_today_or_tomorrow,app_today,at_gym'],
            'duration_days'    => ['required', 'integer', 'between:1,30'],
            'max_attendance'   => ['sometimes', 'nullable', 'integer', 'min:1'],
            'show_negotiation' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'service_ids.required' => __('Pick exactly 3 services.'),
            'service_ids.size'     => __('Pick exactly 3 services.'),
            'service_ids.*.distinct' => __('Pick exactly 3 services.'),
            'bundle_price.min'     => __('Enter a price above zero.'),
            'bundle_price.required' => __('Enter a price above zero.'),
            'duration_days.*'      => __('Pick between 1 and 30 days.'),
            'max_attendance.min'   => __('Enter at least one trainee.'),
        ];
    }
}
