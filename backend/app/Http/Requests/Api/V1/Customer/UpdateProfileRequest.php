<?php

namespace App\Http\Requests\Api\V1\Customer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Every field is optional; only the ones sent change.
 */
class UpdateProfileRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'locale' => ['sometimes', 'string', Rule::in((array) config('platform.locales'))],
            'push_opt_in' => ['sometimes', 'boolean'],
            'wa_opt_in' => ['sometimes', 'boolean'],
            'birthday' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
        ];
    }
}
