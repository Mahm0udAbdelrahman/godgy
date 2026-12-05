<?php

namespace App\Http\Requests\V1\Owner;

use App\Enums\EquipmentEnum;
use App\Enums\PriceTierEnum;
use App\Enums\ServiceKindEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * GymSubmission (contract §7.4). Errors use the app's keys:
 * services, services.<i>.name, services.<i>.windows, services.<i>.windows.<window>.price|max_attendance|to,
 * services.<i>.min_accepted_price.
 */
class GymSubmitRequest extends FormRequest
{
    use AuthorizesGymPermission;

    public const PERMISSION = null;
    public const OWNER_ONLY = true;

    public function rules(): array
    {
        return [
            'equipment'   => ['sometimes', 'array'],
            'equipment.*' => [Rule::in(EquipmentEnum::values())],
            'services'    => ['present', 'array'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $services = $this->input('services');
            if (! is_array($services) || $services === []) {
                $v->errors()->add('services', __('Add at least one service.'));

                return;
            }

            foreach (array_values($services) as $i => $s) {
                $p = "services.$i";
                if (! is_array($s)) {
                    $v->errors()->add($p, __('Add at least one service.'));
                    continue;
                }
                if (trim((string) ($s['name'] ?? '')) === '') {
                    $v->errors()->add("$p.name", __('Name the service.'));
                }
                if (! in_array($s['kind'] ?? null, ServiceKindEnum::values(), true)) {
                    $v->errors()->add("$p.kind", __('Pick the service type.'));
                }

                $windows = collect(is_array($s['windows'] ?? null) ? $s['windows'] : []);
                $names   = $windows->pluck('window')->filter()->unique();
                if ($windows->count() !== 3 || $names->count() !== 3 || $names->diff(PriceTierEnum::values())->isNotEmpty()) {
                    $v->errors()->add("$p.windows", __('Price all three windows.'));
                    continue;
                }

                foreach ($windows as $w) {
                    $k = "$p.windows.{$w['window']}";
                    if (! preg_match('/^\d{2}:\d{2}$/', (string) ($w['from'] ?? '')) || ! preg_match('/^\d{2}:\d{2}$/', (string) ($w['to'] ?? ''))) {
                        $v->errors()->add("$k.to", __('Set the window times.'));
                    } elseif ($w['from'] === $w['to']) {
                        $v->errors()->add("$k.to", __('A window must end after it starts.'));
                    }
                    if (! is_numeric($w['price'] ?? null) || $w['price'] <= 0) {
                        $v->errors()->add("$k.price", __('Enter a price above zero.'));
                    }
                    if (! is_numeric($w['max_attendance'] ?? null) || $w['max_attendance'] <= 0) {
                        $v->errors()->add("$k.max_attendance", __('Enter at least one trainee.'));
                    }
                }

                if (! empty($s['negotiation_enabled'])) {
                    $min      = $s['min_accepted_price'] ?? null;
                    $cheapest = (int) $windows->min('price');
                    if (! is_numeric($min) || $min <= 0) {
                        $v->errors()->add("$p.min_accepted_price", __('Set the lowest price you accept.'));
                    } elseif ($min > $cheapest) {
                        $v->errors()->add("$p.min_accepted_price", __("The minimum can't be above the cheapest window (:price).", ['price' => $cheapest]));
                    }
                }
            }
        }];
    }
}
