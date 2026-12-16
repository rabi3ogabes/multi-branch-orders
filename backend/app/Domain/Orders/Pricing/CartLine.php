<?php

namespace App\Domain\Orders\Pricing;

use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\Product;

/**
 * One cart line after its product and options were checked against the
 * brand menu (before any branch is chosen).
 */
final readonly class CartLine
{
    /**
     * @param  list<Option>  $options  each loaded with its group
     */
    public function __construct(
        public Product $product,
        public int $quantity,
        public array $options,
        public ?string $notes,
    ) {}

    /**
     * @return list<int>
     */
    public function optionIds(): array
    {
        return array_map(fn (Option $o) => $o->id, $this->options);
    }
}
