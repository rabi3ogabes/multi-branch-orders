<?php

namespace App\Domain\Marketing\Campaigns;

/**
 * The reward a campaign hands out as a personal coupon. `type` is a CouponType value
 * (percent | fixed | free_delivery | bogo). `value`: percent points for percent, minor
 * units for fixed, ignored for free_delivery and bogo.
 */
final readonly class CouponSpec
{
    public function __construct(
        public string $type,
        public int $value = 0,
        public ?int $maxDiscount = null,
        public int $minSubtotal = 0,
        public int $validDays = 7,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            type: (string) $data['type'],
            value: (int) ($data['value'] ?? 0),
            maxDiscount: isset($data['max_discount']) ? (int) $data['max_discount'] : null,
            minSubtotal: (int) ($data['min_subtotal'] ?? 0),
            validDays: (int) ($data['valid_days'] ?? 7),
        );
    }

    /** @return array{type: string, value: int, max_discount: int|null, min_subtotal: int, valid_days: int} */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'value' => $this->value,
            'max_discount' => $this->maxDiscount,
            'min_subtotal' => $this->minSubtotal,
            'valid_days' => $this->validDays,
        ];
    }
}
