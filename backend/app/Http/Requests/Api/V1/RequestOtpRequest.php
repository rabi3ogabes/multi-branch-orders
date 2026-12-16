<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Otp\OtpChannel;
use App\Domain\Identity\Otp\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RequestOtpRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');
        if (is_string($phone)) {
            $this->merge(['phone' => PhoneNumber::normalize($phone) ?? $phone]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'channel' => ['sometimes', Rule::enum(OtpChannel::class)],
            'app' => ['required', Rule::enum(ClientApp::class)],
        ];
    }

    public function phone(): string
    {
        return $this->string('phone')->toString();
    }

    public function channel(): OtpChannel
    {
        return $this->enum('channel', OtpChannel::class) ?? OtpChannel::Sms;
    }

    public function app(): ClientApp
    {
        /** @var ClientApp */
        return $this->enum('app', ClientApp::class);
    }
}
