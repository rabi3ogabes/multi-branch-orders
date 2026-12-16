<?php

namespace App\Domain\Orders;

use App\Domain\Orders\Enums\OrderStatus;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A status change the lifecycle doesn't allow. */
final class TransitionDenied extends RuntimeException
{
    public function __construct(
        public readonly OrderStatus $from,
        public readonly OrderStatus $to,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function between(OrderStatus $from, OrderStatus $to): self
    {
        return new self($from, $to, __('orders.errors.transition', ['from' => $from->label(), 'to' => $to->label()]));
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'from' => $this->from->value,
            'to' => $this->to->value,
        ], 409);
    }
}
