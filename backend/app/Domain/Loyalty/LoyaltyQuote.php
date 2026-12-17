<?php

namespace App\Domain\Loyalty;

/**
 * Points on one cart: what the customer has, what they may use and what
 * using them takes off the total.
 */
final readonly class LoyaltyQuote
{
    public function __construct(
        public bool $enabled,
        public int $balance,
        public int $pointValue,
        public int $maxPoints,
        public int $appliedPoints,
    ) {}

    public static function none(int $pointValue = 5): self
    {
        return new self(false, 0, $pointValue, 0, 0);
    }

    /** Minor units off the order. */
    public function discount(): int
    {
        return $this->appliedPoints * $this->pointValue;
    }

    /**
     * @return array{enabled: bool, balance: int, point_value: int, max_points: int, applied_points: int, discount: int}
     */
    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'balance' => $this->balance,
            'point_value' => $this->pointValue,
            'max_points' => $this->maxPoints,
            'applied_points' => $this->appliedPoints,
            'discount' => $this->discount(),
        ];
    }
}
