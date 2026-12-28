<?php

namespace App\Domain\Notifications\Listeners;

use App\Domain\Customers\Models\Customer;
use App\Domain\Notifications\Customer\CustomerOrderMessages;
use App\Domain\Notifications\Preferences\CustomerPreferences;
use App\Domain\Notifications\Router\Notification;
use App\Domain\Notifications\Router\NotificationKind;
use App\Domain\Notifications\Router\NotificationRouter;
use App\Domain\Notifications\Router\Recipient;
use App\Domain\Orders\Events\OrderRerouted;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Shared\Queue\ReliableQueueWork;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells the customer about the order updates they care about (see
 * CustomerOrderMessages), on the cheapest channel that reaches them. Queued,
 * so a status change never waits on FCM, WhatsApp or SMTP.
 */
final class NotifyCustomerOfOrderStatus implements ShouldQueue
{
    use InteractsWithQueue;
    use ReliableQueueWork;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(
        private readonly CustomerOrderMessages $messages,
        private readonly NotificationRouter $router,
        private readonly CustomerPreferences $preferences,
    ) {}

    public function shouldQueue(OrderStatusChanged|OrderRerouted $event): bool
    {
        return $event instanceof OrderRerouted || $this->messages->updateFor($event->order, $event->from, $event->to) !== null;
    }

    public function handle(OrderStatusChanged|OrderRerouted $event): void
    {
        $notification = $event instanceof OrderRerouted
            ? $this->messages->forReroute($event->order)
            : $this->forChange($event);

        if ($notification instanceof Notification) {
            // A retry does not message the customer again if an earlier try did.
            $this->deliverOnce(fn () => $this->notify($event->order->customer_id, $notification));
        }
    }

    private function forChange(OrderStatusChanged $event): ?Notification
    {
        $update = $this->messages->updateFor($event->order, $event->from, $event->to);

        return $update === null ? null : $this->messages->forStatus($event->order, $update);
    }

    private function notify(int $customerId, Notification $notification): void
    {
        $customer = Customer::query()->with('user')->find($customerId);
        if ($customer === null) {
            return;
        }

        $this->router->route($notification, new Recipient(
            $customer->user,
            $this->preferences->for($customer, NotificationKind::OrderUpdate),
        ));
    }
}
