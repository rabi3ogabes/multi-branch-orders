<?php

namespace App\Http\Requests\Api\V1\Driver;

use Illuminate\Foundation\Http\FormRequest;

/** D13: today (default) or this week. */
class EarningsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['period' => ['nullable', 'string', 'in:today,week']];
    }

    public function period(): string
    {
        return (string) ($this->validated('period') ?? 'today');
    }
}
