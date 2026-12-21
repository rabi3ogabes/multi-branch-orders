<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->tokenCan('app:customer');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:40'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'zone' => ['sometimes', 'nullable', 'string', 'max:10'],
            'street' => ['sometimes', 'nullable', 'string', 'max:255'],
            'building' => ['sometimes', 'nullable', 'string', 'max:60'],
            'floor' => ['sometimes', 'nullable', 'string', 'max:20'],
            'apartment' => ['sometimes', 'nullable', 'string', 'max:20'],
            'directions' => ['sometimes', 'nullable', 'string', 'max:500'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{6,20}$/'],
            'car_plate' => ['sometimes', 'nullable', 'string', 'max:15'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
