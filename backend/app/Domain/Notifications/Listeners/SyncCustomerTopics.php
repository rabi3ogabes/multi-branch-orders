<?php

namespace App\Domain\Notifications\Listeners;

use App\Domain\Customers\Models\Customer;
use App\Domain\Notifications\Push\TopicSubscriptions;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Shared\Queue\ReliableQueueWork;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * A delivered order makes the customer part of that brand's and that
 * branch's audience: their app installs join the brand and area topics.
 */
final class SyncCustomerTopics implements ShouldQueue
{
    use InteractsWithQueue;
    use ReliableQueueWork;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(private readonly TopicSubscriptions $topics) {}

    public function shouldQueue(OrderStatusChanged $event): bool
    {
        return $event->to === OrderStatus::Delivered;
    }

    public function handle(OrderStatusChanged $event): void
    {
        $customer = Customer::query()->find($event->order->customer_id);
        if ($customer !== null) {
            $this->topics->sync($customer);
        }
    }
}
