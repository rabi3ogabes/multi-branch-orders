<?php

namespace App\Domain\Notifications\Listeners;

use App\Domain\Dispatch\Events\OfferMade;
use App\Domain\Dispatch\Events\TripUpdated;
use App\Domain\Dispatch\Events\TripWithdrawn;
use App\Domain\Notifications\DriverPush;
use App\Domain\Shared\Queue\DeliveryGuard;
use App\Domain\Shared\Queue\ReliableQueueWork;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Wakes the driver app: a new offer (with its countdown), a trip taken
 * away, or a trip changed by someone other than the driver. Queued, so the
 * dispatcher never waits on FCM.
 */
final class SendDriverPush implements ShouldQueue
{
    use InteractsWithQueue;
    use ReliableQueueWork;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [2, 5];

    public function __construct(private readonly DriverPush $push) {}

    public function shouldQueue(OfferMade|TripWithdrawn|TripUpdated $event): bool
    {
        return ! $event instanceof TripUpdated || $event->notify !== null;
    }

    public function handle(OfferMade|TripWithdrawn|TripUpdated $event): void
    {
        // A retried job does not push the same thing twice.
        $this->deliverOnce(fn () => app(DeliveryGuard::class)->once('push', fn () => $this->push($event)));
    }

    private function push(OfferMade|TripWithdrawn|TripUpdated $event): void
    {
        match (true) {
            $event instanceof OfferMade => $this->push->send($event->userId, DriverPush::OFFER, [
                'offer_id' => (string) $event->offerId,
                'trip_id' => (string) $event->tripId,
                'expires_at' => (string) ($event->offer['expires_at'] ?? ''),
                'expires_in_s' => (string) $event->secondsLeft(),
                'earnings' => (string) ($event->offer['earnings'] ?? 0),
            ], [
                'amount' => $this->money((int) ($event->offer['earnings'] ?? 0), (string) ($event->offer['currency'] ?? '')),
                'branch' => (string) (is_array($event->offer['branch'] ?? null) ? ($event->offer['branch']['name'] ?? '') : ''),
                'count' => (int) ($event->offer['orders_count'] ?? 1),
            ]),
            $event instanceof TripWithdrawn => $this->push->send($event->userId, DriverPush::TRIP_WITHDRAWN, [
                'trip_id' => (string) $event->tripId,
                'reason' => $event->reason->value,
            ]),
            default => $this->push->send($event->userId, DriverPush::TRIP_UPDATED, [
                'trip_id' => (string) $event->tripId,
                'reason' => (string) $event->notify,
                'next_action' => (string) ($event->trip['next_action'] ?? ''),
            ]),
        };
    }

    private function money(int $minor, string $currency): string
    {
        return trim($currency.' '.number_format($minor / 100, 2, '.', ''));
    }
}
