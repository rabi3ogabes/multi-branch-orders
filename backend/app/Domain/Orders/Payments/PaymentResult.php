<?php

namespace App\Domain\Orders\Payments;

use App\Domain\Orders\Enums\PaymentStatus;

final readonly class PaymentResult
{
    public function __construct(
        public PaymentStatus $status,
        public ?string $reference = null,
    ) {}

    public function failed(): bool
    {
        return $this->status === PaymentStatus::Failed;
    }
}
