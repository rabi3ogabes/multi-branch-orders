<?php

namespace App\Domain\Orders\Routing;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Pricing\PricedCart;

/**
 * The branch an order would go to, what it costs and when it arrives.
 */
final readonly class Quote
{
    public function __construct(
        public Branch $branch,
        public OrderType $type,
        public PricedCart $cart,
        public ?float $distanceKm,
        public int $deliveryFee,
        public int $prepMinutes,
        public int $etaMinutes,
        public float $score,
    ) {}

    public function subtotal(): int
    {
        return $this->cart->subtotal();
    }
}
