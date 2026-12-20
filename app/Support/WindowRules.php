<?php

namespace App\Support;

use App\Enums\PriceTierEnum;
use App\Enums\ServiceKindEnum;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

/**
 * Window rules shared by the owner's service editor and the gym submission:
 * - a subscription is priced in the four windows, any other service in the three timed ones;
 * - `any_time` costs more than every other window of the same service.
 * Errors are keyed `<prefix>windows.<window>.price` like the other window errors.
 */
class WindowRules
{
    /**
     * @param Collection<int, array> $windows the request's window rows
     * @param bool $requireAll true at submission: every window of the kind must be priced
     */
    public static function check(Validator $v, string $prefix, ServiceKindEnum $kind, Collection $windows, bool $requireAll): void
    {
        $allowed = PriceTierEnum::valuesFor($kind);
        $names   = $windows->pluck('window')->filter()->unique();

        foreach ($names->diff($allowed) as $name) {
            if (in_array($name, PriceTierEnum::values(), true)) {
                $v->errors()->add("{$prefix}windows.$name.price", __('Any time is only for subscriptions.'));
            }
        }

        if ($requireAll && ($windows->count() !== count($allowed) || $names->count() !== count($allowed) || $names->diff($allowed)->isNotEmpty())) {
            $v->errors()->add("{$prefix}windows", $kind->isSubscription()
                ? __('Price all four windows.')
                : __('Price all three windows.'));
        }

        $anyTime = $windows->firstWhere('window', PriceTierEnum::ANY_TIME->value);
        if ($anyTime && is_numeric($anyTime['price'] ?? null)) {
            $highest = $windows->where('window', '!=', PriceTierEnum::ANY_TIME->value)
                ->pluck('price')->filter(fn ($p) => is_numeric($p))->max();
            if ($highest !== null && (float) $anyTime['price'] <= (float) $highest) {
                $v->errors()->add("{$prefix}windows.any_time.price", __('Any time must cost more than every other window (above :price).', ['price' => (int) $highest]));
            }
        }
    }
}
