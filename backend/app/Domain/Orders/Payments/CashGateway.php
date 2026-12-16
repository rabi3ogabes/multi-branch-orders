<?php

namespace App\Domain\Orders\Payments;

use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;

/**
 * Cash on delivery, or at the counter. Nothing to hold; it is paid when the
 * order changes hands. Driver cash is reconciled per shift (Phase 4).
 */
final class CashGateway implements PaymentGateway
{
    public function authorize(Order $order): PaymentResult
    {
        return new PaymentResult(PaymentStatus::Pending);
    }

    public function capture(Order $order): PaymentResult
    {
        return new PaymentResult(PaymentStatus::Paid, $order->payment_reference);
    }

    public function void(Order $order): PaymentResult
    {
        return new PaymentResult(PaymentStatus::Voided, $order->payment_reference);
    }

    public function refund(Order $order): PaymentResult
    {
        return new PaymentResult(PaymentStatus::Refunded, $order->payment_reference);
    }
}
