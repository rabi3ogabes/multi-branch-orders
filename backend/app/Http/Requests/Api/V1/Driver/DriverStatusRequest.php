<?php

namespace App\Http\Requests\Api\V1\Driver;

use Illuminate\Foundation\Http\FormRequest;

/** D2: go online or offline. */
class DriverStatusRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['status' => ['required', 'string', 'in:online,offline']];
    }

    public function online(): bool
    {
        return $this->validated('status') === 'online';
    }
}
