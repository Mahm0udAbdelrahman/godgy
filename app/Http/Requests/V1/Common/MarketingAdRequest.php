<?php

namespace App\Http\Requests\V1\Common;

use App\Enums\MarketingCategoryEnum;
use App\Enums\MarketingPaymentMethodEnum;
use App\Enums\StaffPermissionEnum;
use App\Enums\UserTypeEnum;
use App\Exceptions\BusinessException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * multipart POST /marketing/ads (owner side, contract §8.10). Trainees → 403; staff need switches_ads.
 */
class MarketingAdRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! in_array($user->type, [UserTypeEnum::GYM, UserTypeEnum::STAFF], true)) {
            throw BusinessException::forbidden(__('This is for gym owners and their staff.'));
        }
        if ($user->type === UserTypeEnum::STAFF && ! $user->staffMemberships->where('is_active', true)->contains(fn ($m) => $m->hasPermission(StaffPermissionEnum::SWITCHES_ADS->value))) {
            throw BusinessException::forbidden(__("You don't have permission for this."));
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'seller_name'        => ['sometimes', 'nullable', 'string', 'max:80'],
            'title'              => ['required', 'string', 'min:3', 'max:120'],
            'description'        => ['present', 'nullable', 'string', 'max:2000'],
            'price'              => ['sometimes', 'nullable', 'integer', 'min:0'],
            'category'           => ['sometimes', 'nullable', Rule::in(MarketingCategoryEnum::values())],
            'phone'              => ['required', 'string', 'regex:/^\+?\d{10,15}$/'],
            'duration_days'      => ['required', 'integer', 'in:1,2,3'],
            'payment_method'     => ['required', Rule::in([MarketingPaymentMethodEnum::PACKAGE->value, MarketingPaymentMethodEnum::MANUAL_TRANSFER->value])],
            'transfer_reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'images'             => ['sometimes', 'array', 'max:4'],
            'images.*'           => ['image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
            'receipt'            => ['sometimes', 'nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.*' => __('Give the ad a title.'),
            'phone.*' => __('Enter a phone number people can call.'),
            'duration_days.*' => __('Pick 1, 2 or 3 days.'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($this->input('payment_method') === MarketingPaymentMethodEnum::MANUAL_TRANSFER->value
                && trim((string) $this->input('transfer_reference')) === '' && ! $this->hasFile('receipt')) {
                $v->errors()->add('transfer_reference', __('Add the transfer reference or attach the receipt.'));
            }
        }];
    }
}
