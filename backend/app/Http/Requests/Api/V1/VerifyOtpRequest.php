<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\ClientApp;
use Illuminate\Validation\Rule;

class VerifyOtpRequest extends RequestOtpRequest
{
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'code' => ['required', 'string', 'digits:'.(int) config('platform.otp.length', 6)],
            'app' => ['required', Rule::enum(ClientApp::class)],
            'device_name' => ['required', 'string', 'max:100'],
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            // Optional: register for push in the same round trip.
            'fcm_token' => ['sometimes', 'nullable', 'string', 'max:512'],
            'platform' => ['required_with:fcm_token', Rule::in(['android', 'ios', 'web'])],
            'app_version' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }
}
