<?php
namespace App\Http\Requests\Dashboard\Gym;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGymRequest extends FormRequest
{
    /**
     * Determine if the gym is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Owner account fields + the gym (place) fields under gym[...].
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name'     => 'required|string|max:255',
            'email'    => ['required', 'email', Rule::unique('users')],
            'phone'    => [
                'required',
                'string',
                'regex:/^[0-9]+$/',
                Rule::unique('users'),
            ],
            'password' => 'required|string|min:8',
            'is_active'  => ['required', 'boolean'],
            'image'    => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,svg', 'max:2048'],
        ] + self::gymRules();
    }

    /**
     * Rules for the gym created by the admin (also used when adding a gym to an existing owner).
     */
    public static function gymRules(): array
    {
        return [
            'gym'                => 'required|array',
            'gym.name_ar'        => 'required|string|max:255',
            'gym.name_en'        => 'required|string|max:255',
            'gym.city_id'        => 'required|exists:cities,id',
            'gym.region_id'      => ['nullable', Rule::exists('regions', 'id')->where('city_id', request('gym.city_id'))],
            'gym.address'        => 'nullable|string|max:500',
            'gym.phone'          => 'nullable|string|max:20',
            'gym.description_ar' => 'nullable|string|max:5000',
            'gym.description_en' => 'nullable|string|max:5000',
            'gym.logo'           => 'nullable|image|max:5120',
            'gym.cover'          => 'nullable|image|max:5120',
            'gym.approve'        => 'nullable|boolean',
        ];
    }

    public function attributes(): array
    {
        return [
            'gym.name_ar'   => __('Gym name (Arabic)'),
            'gym.name_en'   => __('Gym name (English)'),
            'gym.city_id'   => __('Governorate'),
            'gym.region_id' => __('Region'),
        ];
    }
}
