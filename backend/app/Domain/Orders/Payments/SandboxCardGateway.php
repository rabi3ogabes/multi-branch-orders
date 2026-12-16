<?php

namespace App\Domain\Orders\Payments;

use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Approves every card, for local development and tests. A real local
 * gateway (Moyasar, HyperPay, Tap…) replaces it behind PaymentGateway.
 * Refuses to run in production, so a misconfigured server can never take
 * orders it won't get paid for.
 */
final class SandboxCardGateway implements PaymentGateway
{
    public function __construct()
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The sandbox card gateway cannot run in production. Set PAYMENT_CARD_DRIVER.');
        }
    }

    public function authorize(Order $order): PaymentResult
    {
        return new PaymentResult(PaymentStatus::Authorized, 'sbx_'.Str::lower(Str::random(20)));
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
