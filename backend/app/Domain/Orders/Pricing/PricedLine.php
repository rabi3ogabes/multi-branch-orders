<?php

namespace App\Domain\Orders\Pricing;

/**
 * A cart line priced at one branch.
 */
final readonly class PricedLine
{
    public function __construct(
        public CartLine $line,
        public int $unitPrice,
        public int $optionsTotal,
        public bool $available,
    ) {}

    public function lineTotal(): int
    {
        return ($this->unitPrice + $this->optionsTotal) * $this->line->quantity;
    }
}
