<?php

namespace App\Domain\Notifications\Listeners;

use App\Domain\Notifications\Managers\ManagerAlerts;
use App\Domain\Orders\Events\OrderAcceptanceEscalated;
use App\Domain\Shared\Queue\ReliableQueueWork;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Level 2 of the acceptance escalation: the branch managers hear about the
 * order on their own phones (push, else WhatsApp, else e-mail), on top of
 * the tablet's louder alarm.
 */
final class AlertManagersOfUnacceptedOrder implements ShouldQueue
{
    use InteractsWithQueue;
    use ReliableQueueWork;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 15];

    public function __construct(private readonly ManagerAlerts $alerts) {}

    public function shouldQueue(OrderAcceptanceEscalated $event): bool
    {
        return $event->level === OrderAcceptanceEscalated::MANAGER;
    }

    public function handle(OrderAcceptanceEscalated $event): void
    {
        // A retry does not alert again the managers an earlier try reached.
        $this->deliverOnce(fn () => $this->alerts->unaccepted($event->order, $event->waitingSeconds));
    }
}
