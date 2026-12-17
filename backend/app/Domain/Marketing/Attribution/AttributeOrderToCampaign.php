<?php

namespace App\Domain\Marketing\Attribution;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;

/**
 * An order leaving `placed` (accepted or waiting for the branch) is credited
 * to a campaign message; its later end (delivered or cancelled) settles the
 * revenue.
 */
final class AttributeOrderToCampaign
{
    public function __construct(private readonly Attribution $attribution) {}

    public function handle(OrderStatusChanged $event): void
    {
        if ($event->from === OrderStatus::Placed) {
            $this->attribution->attribute($event->order);
        }

        if ($event->to->isFinal()) {
            $this->attribution->settle($event->order, $event->to);
        }
    }
}
