<?php

namespace App\Http\Requests\Api\V1\Driver;

use App\Domain\Dispatch\Enums\ProofMethod;
use App\Http\Requests\Api\V1\Driver\Concerns\ReadsDriverFix;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * D11: proof of delivery. JSON `{method: otp, otp, cash_collected?}` or
 * multipart `method=photo, photo, cash_collected?` (jpg/png/webp ≤ 8 MB).
 * `lat`, `lng`, `accuracy` count when handing over without "arrived" first.
 */
class DeliverRequest extends FormRequest
{
    use ReadsDriverFix;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', Rule::enum(ProofMethod::class)],
            'otp' => ['required_if:method,otp', 'nullable', 'string', 'max:8'],
            'photo' => ['required_if:method,photo', 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'cash_collected' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            ...$this->fixRules(),
        ];
    }

    public function proofMethod(): ProofMethod
    {
        return ProofMethod::from((string) $this->validated('method'));
    }

    public function otp(): ?string
    {
        $otp = $this->validated('otp');

        return $otp === null ? null : (string) $otp;
    }

    public function photo(): ?UploadedFile
    {
        $photo = $this->file('photo');

        return $photo instanceof UploadedFile ? $photo : null;
    }

    public function cashCollected(): ?int
    {
        $cash = $this->validated('cash_collected');

        return $cash === null ? null : (int) $cash;
    }
}
