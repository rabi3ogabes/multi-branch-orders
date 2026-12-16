<?php

namespace App\Domain\Orders\Payments;

use App\Domain\Orders\Models\Order;

/**
 * One way to collect money. Card gateways hold the amount at checkout,
 * capture it on delivery and release it if the order is cancelled.
 */
interface PaymentGateway
{
    /** At checkout. A failed card stops the order from being placed. */
    public function authorize(Order $order): PaymentResult;

    /** On delivery (or counter handover for pickup). */
    public function capture(Order $order): PaymentResult;

    /** Cancelled before capture. */
    public function void(Order $order): PaymentResult;

    /** Money back after capture. */
    public function refund(Order $order): PaymentResult;
}
