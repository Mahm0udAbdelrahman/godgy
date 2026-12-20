<?php

namespace App\Http\Requests\V1\Owner;

use App\Enums\PriceTierEnum;
use App\Enums\ServiceCategoryEnum;
use App\Enums\ServiceKindEnum;
use App\Enums\StaffPermissionEnum;
use App\Models\GymService;
use App\Models\Service;
use App\Support\WindowRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * ServicePricing body (without id) for POST /owner/gyms/{gym}/services and PUT /owner/services/{service}.
 * Window errors are keyed by window name: windows.<window>.to / windows.<window>.price.
 *
 * A gym can't name its own services: `template` is the key of a visible admin catalog row (required
 * when creating, fixed afterwards). `kind` defaults to the row's kind; a subscription row may be
 * monthly or quarterly.
 */
class ServiceRequest extends FormRequest
{
    use AuthorizesGymPermission;

    public const PERMISSION = 'edit_prices_times';

    public function rules(): array
    {
        return [
            'template'            => [$this->isCreate() ? 'required' : 'sometimes', 'string'],
            'kind'                => ['sometimes', Rule::in(ServiceKindEnum::values())],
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
            'template.required'   => __('Pick a service from the list.'),
            'daily_capacity.min'  => __('Enter at least one trainee.'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $kind = $this->resolveKind($v);
            if (! $kind) {
                return;
            }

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
                if (! preg_match('/^\d{2}:\d{2}$/', $from) || ! preg_match('/^\d{2}:\d{2}$/', $to) || $from === $to || ($from > $to && $name !== PriceTierEnum::ANY_TIME->value)) {
                    $v->errors()->add("windows.$name.to", __('A window must end after it starts.'));
                } elseif ($name !== PriceTierEnum::ANY_TIME->value) {
                    // any time spans the other windows, so only the timed ones can't overlap
                    $valid->push(['from' => $from, 'to' => $to]);
                }
                if (! is_numeric($w['price'] ?? null) || $w['price'] <= 0) {
                    $v->errors()->add("windows.$name.price", __('Enter a price above zero.'));
                }
            }
            if ($windows->pluck('window')->duplicates()->isNotEmpty()) {
                $v->errors()->add('windows', __("Time windows can't overlap."));
            }

            WindowRules::check($v, '', $kind, $windows, false);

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

    /**
     * The catalog row this request prices: the `template` sent when creating, the stored one after.
     */
    public function catalog(): ?Service
    {
        $existing = $this->existing();
        if ($existing) {
            return $existing->service;
        }

        return Service::where('key', (string) $this->input('template'))->where('is_visible', true)->first();
    }

    public function existing(): ?GymService
    {
        $service = $this->route('service');

        return $service instanceof GymService ? $service : null;
    }

    private function isCreate(): bool
    {
        return ! $this->route('service');
    }

    /**
     * The service's kind, checked against its catalog section; null after adding the error.
     */
    private function resolveKind(Validator $v): ?ServiceKindEnum
    {
        $catalog = $this->catalog();
        if (! $catalog) {
            $v->errors()->add('template', __('Pick a service from the list.'));

            return null;
        }

        $category = $catalog->category ?? ServiceCategoryEnum::forKind($catalog->kind);
        $kind     = $this->input('kind') ?? $this->existing()?->kind?->value ?? $catalog->kind->value;
        if (! in_array($kind, $category->kinds(), true)) {
            $v->errors()->add('kind', __('This service type is not available.'));

            return null;
        }

        return ServiceKindEnum::from($kind);
    }
}
