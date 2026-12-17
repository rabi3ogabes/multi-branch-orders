<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Trades a WhatsApp ordering link's token for a customer session. */
class WhatsAppLinkRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{32,128}$/'],
            'device_name' => ['required', 'string', 'max:100'],
            // Optional: register for push in the same round trip.
            'fcm_token' => ['sometimes', 'nullable', 'string', 'max:512'],
            'platform' => ['required_with:fcm_token', Rule::in(['android', 'ios', 'web'])],
            'app_version' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }

    public function token(): string
    {
        return $this->string('token')->toString();
    }
}
