<?php

namespace App\Http\Requests\Api\V1\Driver;

use App\Domain\Dispatch\Enums\FailReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** D12: why the delivery failed. */
class FailDeliveryRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::enum(FailReason::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function reason(): FailReason
    {
        return FailReason::from((string) $this->validated('reason'));
    }

    public function note(): ?string
    {
        $note = $this->validated('note');

        return $note === null ? null : (string) $note;
    }
}
