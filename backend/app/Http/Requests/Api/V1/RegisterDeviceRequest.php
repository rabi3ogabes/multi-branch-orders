<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\ClientApp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterDeviceRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fcm_token' => ['required', 'string', 'max:512'],
            'platform' => ['required', Rule::in(['android', 'ios', 'web'])],
            'app' => ['sometimes', Rule::enum(ClientApp::class)],
            'app_version' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }
}
