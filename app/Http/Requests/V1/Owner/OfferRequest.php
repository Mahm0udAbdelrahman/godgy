<?php

namespace App\Http\Requests\V1\Owner;

use App\Models\GymOffer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /owner/gyms/{gym}/offers (contract §8.9, since 2026-12-05): 1–4 services, an offer price
 * for each, one offer per service. Errors use the contract's keys: service_ids, offer_price,
 * duration_days, reach.
 *
 * Payment (2026-12-13): payment_method `package` (default, from the package balance; `balance` and
 * `wallet` accepted) or a manual
 * transfer — `vodafone_cash`, `insta_pay` (`instapay` accepted), `manual_transfer` — with
 * transfer_reference and / or a receipt image; transfer-paid offers wait for the admin.
 */
class OfferRequest extends FormRequest
{
    use AuthorizesGymPermission;

    public const PERMISSION = 'switches_ads';

    public const MAX_SERVICES = 4;

    public function rules(): array
    {
        return [
            'items'         => ['present'],
            'reach'         => ['required', 'in:area,governorate'],
            'duration_days' => ['required', 'integer', 'in:1,2,3'],
            'payment_method'     => ['sometimes', 'nullable', Rule::in(['package', ...GymOffer::TRANSFER_METHODS])],
            'transfer_reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'receipt'            => ['sometimes', 'nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $aliases = ['instapay' => 'insta_pay', 'balance' => 'package', 'wallet' => 'package'];
        $method  = $this->input('payment_method');
        if (is_string($method) && isset($aliases[$method])) {
            $this->merge(['payment_method' => $aliases[$method]]);
        }
    }

    public function isTransfer(): bool
    {
        return in_array($this->input('payment_method'), GymOffer::TRANSFER_METHODS, true);
    }

    /**
     * @return array{payment_method: ?string, transfer_reference: ?string, receipt: mixed}
     */
    public function payment(): array
    {
        return [
            'payment_method'     => $this->input('payment_method'),
            'transfer_reference' => $this->input('transfer_reference'),
            'receipt'            => $this->file('receipt'),
        ];
    }

    public function messages(): array
    {
        return [
            'items.present'   => __('Pick at least one service.'),
            'duration_days.*' => __('Pick 1, 2 or 3 days.'),
            'reach.*'         => __('Pick who sees the offer.'),
            'payment_method.*' => __('Pick how you pay.'),
            'receipt.*'       => __('The receipt must be an image.'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $items = $this->input('items');
            if (! is_array($items) || $items === []) {
                $v->errors()->add('service_ids', __('Pick at least one service.'));

                return;
            }

            $ids = [];
            foreach ($items as $item) {
                $id = is_array($item) ? filter_var($item['service_id'] ?? null, FILTER_VALIDATE_INT) : false;
                if ($id === false) {
                    $v->errors()->add('service_ids', __('Pick at least one service.'));

                    return;
                }
                $ids[] = $id;

                $price = filter_var($item['offer_price'] ?? null, FILTER_VALIDATE_INT);
                if ($price === false || $price < 1) {
                    $v->errors()->add('offer_price', __('Enter a price above zero.'));

                    return;
                }
            }

            if (count($ids) > self::MAX_SERVICES || count(array_unique($ids)) !== count($ids)) {
                $v->errors()->add('service_ids', __('Up to 4 different services.'));
            }

            if ($this->isTransfer() && trim((string) $this->input('transfer_reference')) === '' && ! $this->hasFile('receipt')) {
                $v->errors()->add('transfer_reference', __('Add the transfer reference or attach the receipt.'));
            }
        }];
    }

    /**
     * @return array<int, array{service_id: int, offer_price: int}>
     */
    public function items(): array
    {
        return array_map(fn ($i) => ['service_id' => (int) $i['service_id'], 'offer_price' => (int) $i['offer_price']], array_values($this->input('items')));
    }
}
