<?php

namespace App\Domain\Orders\Routing;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * No branch can take this order, with the clearest reason we can give
 * ("outside zone", "closed until 18:00", "fries sold out").
 */
final class RouteUnavailable extends RuntimeException
{
    /**
     * @param  list<string>  $items
     */
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly ?CarbonImmutable $availableAt = null,
        public readonly array $items = [],
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'reason' => $this->reason,
            'available_at' => $this->availableAt?->toIso8601String(),
            'items' => $this->items,
        ], 422);
    }
}
