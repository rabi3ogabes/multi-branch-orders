<?php

namespace App\Domain\Orders\Pricing;

/**
 * The cart as one branch would sell it.
 */
final readonly class PricedCart
{
    /**
     * @param  list<PricedLine>  $lines
     */
    public function __construct(public array $lines) {}

    public function subtotal(): int
    {
        return array_sum(array_map(fn (PricedLine $l) => $l->lineTotal(), $this->lines));
    }

    public function isAvailable(): bool
    {
        return $this->unavailableNames() === [];
    }

    /**
     * Names of what this branch can't sell right now.
     *
     * @return list<string>
     */
    public function unavailableNames(?string $locale = null): array
    {
        $names = [];
        foreach ($this->lines as $priced) {
            if (! $priced->available) {
                $names[] = $priced->line->product->localized('name', $locale);
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Prep minutes of each line, for the prep-time predictor.
     *
     * @return list<array{minutes: int, quantity: int}>
     */
    public function prepLines(): array
    {
        return array_map(fn (PricedLine $l) => [
            'minutes' => $l->line->product->prep_minutes,
            'quantity' => $l->line->quantity,
        ], $this->lines);
    }
}
