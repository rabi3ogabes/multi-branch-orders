<?php

namespace App\Domain\Orders\Payments;

use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;
use Illuminate\Contracts\Container\Container;
use Illuminate\Validation\ValidationException;

/**
 * Picks the gateway for a payment method and keeps the order's payment
 * fields in step with what the gateway reported.
 */
final class Payments
{
    public function __construct(private readonly Container $container) {}

    public function supports(PaymentMethod $method): bool
    {
        return $method === PaymentMethod::Cash || $this->cardDriver() !== null;
    }

    /** @return list<PaymentMethod> what a customer can pay with today, cash first */
    public function offered(): array
    {
        return array_values(array_filter(PaymentMethod::cases(), $this->supports(...)));
    }

    public function gateway(PaymentMethod $method): PaymentGateway
    {
        return match ($method) {
            PaymentMethod::Cash => $this->container->make(CashGateway::class),
            PaymentMethod::Card => match ($this->cardDriver()) {
                'sandbox' => $this->container->make(SandboxCardGateway::class),
                default => throw ValidationException::withMessages(['payment_method' => __('orders.payment.card_unavailable')]),
            },
        };
    }

    /** @throws ValidationException when the card is declined */
    public function authorize(Order $order): void
    {
        $result = $this->gateway($order->payment_method)->authorize($order);
        if ($result->failed()) {
            throw ValidationException::withMessages(['payment_method' => __('orders.payment.failed')]);
        }
        $this->record($order, $result);
    }

    /** Delivered: take the money. */
    public function settle(Order $order): void
    {
        if (in_array($order->payment_status, [PaymentStatus::Pending, PaymentStatus::Authorized], true)) {
            $this->record($order, $this->gateway($order->payment_method)->capture($order));
        }
    }

    /** Cancelled: release a hold, or refund what was taken. */
    public function release(Order $order): void
    {
        $gateway = $this->gateway($order->payment_method);

        match ($order->payment_status) {
            PaymentStatus::Pending, PaymentStatus::Authorized => $this->record($order, $gateway->void($order)),
            PaymentStatus::Paid => $this->record($order, $gateway->refund($order)),
            default => null,
        };
    }

    public function refund(Order $order): void
    {
        $this->record($order, $this->gateway($order->payment_method)->refund($order));
    }

    private function record(Order $order, PaymentResult $result): void
    {
        $order->payment_status = $result->status;
        $order->payment_reference = $result->reference ?? $order->payment_reference;
    }

    private function cardDriver(): ?string
    {
        $driver = config('platform.payments.card_driver');
        if (! is_string($driver) || $driver === '' || $driver === 'null') {
            return null;
        }

        // A copied .env must never take real orders on the sandbox: production offers cash only.
        return $driver === 'sandbox' && app()->isProduction() ? null : $driver;
    }
}
