<?php

namespace App\Http\Requests\Dashboard\SendNotification;

use Illuminate\Foundation\Http\FormRequest;

class SendNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'audience' => 'required|in:all,trainee,owner',
            'title_ar' => 'required|string|max:255',
            'title_en' => 'required|string|max:255',
            'body_ar'  => 'required|string|max:2000',
            'body_en'  => 'required|string|max:2000',
        ];
    }
}
