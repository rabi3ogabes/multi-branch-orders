<?php

namespace App\Domain\Shared\Queue;

/**
 * How a queued live update (an event that implements ShouldBroadcast) retries, set on each
 * event as #[Tries(BroadcastRetry::TRIES)] #[Backoff(BroadcastRetry::BACKOFF)].
 *
 * Every deploy restarts the websocket server (Reverb) for about 20 seconds. Without a
 * backoff, the worker's three tries ran back to back, so every update sent in that gap
 * failed for good, and a busy minute tripped the "background jobs failing" alert. These
 * tries are spread over about 50 seconds instead; the apps also refresh on their own.
 */
final class BroadcastRetry
{
    public const int TRIES = 5;

    /** Seconds before each retry: tries at about 0, 2, 7, 22 and 52 seconds. */
    public const array BACKOFF = [2, 5, 15, 30];
}
