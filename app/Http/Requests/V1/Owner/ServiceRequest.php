<?php

namespace App\Http\Requests\V1\Owner;

use App\Enums\PriceTierEnum;
use App\Enums\ServiceKindEnum;
use App\Enums\StaffPermissionEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * ServicePricing body (without id) for POST /owner/gyms/{gym}/services and PUT /owner/services/{service}.
 * Window errors are keyed by window name: windows.<window>.to / windows.<window>.price.
 */
class ServiceRequest extends FormRequest
{
    use AuthorizesGymPermission;

    public const PERMISSION = 'edit_prices_times';

    public function rules(): array
    {
        return [
            'name'                => ['required', 'string', 'max:120'],
            'kind'                => ['required', Rule::in(ServiceKindEnum::values())],
            'duration_days'       => ['sometimes', 'nullable', 'integer', 'min:1', 'max:365'],
            'daily_capacity'      => ['required', 'integer', 'min:1'],
            'negotiation_enabled' => ['sometimes', 'boolean'],
            'min_accepted_price'  => ['sometimes', 'nullable', 'integer'],
            'is_active'           => ['sometimes', 'boolean'],
            'windows'             => ['present', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'       => __('Name the service.'),
            'daily_capacity.min'  => __('Enter at least one trainee.'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $windows = collect(is_array($this->input('windows')) ? $this->input('windows') : []);
            if ($windows->isEmpty()) {
                $v->errors()->add('windows', __('Add at least one time window.'));

                return;
            }

            $valid = collect();
            foreach ($windows as $w) {
                $name = $w['window'] ?? null;
                if (! in_array($name, PriceTierEnum::values(), true)) {
                    $v->errors()->add('windows', __('Unknown window.'));
                    continue;
                }
                $from = (string) ($w['from'] ?? '');
                $to   = (string) ($w['to'] ?? '');
                if (! preg_match('/^\d{2}:\d{2}$/', $from) || ! preg_match('/^\d{2}:\d{2}$/', $to) || $from >= $to) {
                    $v->errors()->add("windows.$name.to", __('A window must end after it starts.'));
                } else {
                    $valid->push(['from' => $from, 'to' => $to]);
                }
                if (! is_numeric($w['price'] ?? null) || $w['price'] <= 0) {
                    $v->errors()->add("windows.$name.price", __('Enter a price above zero.'));
                }
            }
            if ($windows->pluck('window')->duplicates()->isNotEmpty()) {
                $v->errors()->add('windows', __("Time windows can't overlap."));
            }

            $sorted = $valid->sortBy('from')->values();
            for ($i = 1; $i < $sorted->count(); $i++) {
                if ($sorted[$i]['from'] < $sorted[$i - 1]['to']) {
                    $v->errors()->add('windows', __("Time windows can't overlap."));
                    break;
                }
            }

            if ($this->boolean('negotiation_enabled')) {
                $min    = $this->input('min_accepted_price');
                $prices = $windows->pluck('price')->filter(fn ($p) => is_numeric($p));
                if (! is_numeric($min) || $min <= 0) {
                    $v->errors()->add('min_accepted_price', __('Set the lowest price you accept.'));
                } elseif ($prices->isNotEmpty() && $min > $prices->min()) {
                    $v->errors()->add('min_accepted_price', __("The minimum can't be above the cheapest window (:price).", ['price' => (int) $prices->min()]));
                }
            }
        }];
    }
}
