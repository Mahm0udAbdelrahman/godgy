<?php

namespace App\Http\Requests\V1\Owner;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT /owner/gyms/{gym}/negotiation: services[] of {id, negotiation_enabled, min_accepted_price}.
 * Per-row errors (keyed by service id) are raised by the service.
 */
class NegotiationSettingsRequest extends FormRequest
{
    use AuthorizesGymPermission;

    public const PERMISSION = 'edit_prices_times';

    public function rules(): array
    {
        return [
            'services'                       => ['required', 'array', 'min:1'],
            'services.*.id'                  => ['required', 'integer'],
            'services.*.negotiation_enabled' => ['required', 'boolean'],
            'services.*.min_accepted_price'  => ['nullable', 'integer'],
        ];
    }
}
