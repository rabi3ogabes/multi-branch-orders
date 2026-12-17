<?php

namespace App\Domain\Notifications\Router;

use App\Domain\Notifications\Enums\NotificationChannel;

/**
 * One decision per channel, cheapest first. The router tries the `use`
 * decisions in order and stops at the first that gets through.
 */
final readonly class RoutePlan
{
    /**
     * @param  list<ChannelDecision>  $decisions
     */
    public function __construct(public array $decisions) {}

    /** @return list<ChannelDecision> */
    public function candidates(): array
    {
        return array_values(array_filter($this->decisions, fn (ChannelDecision $d) => $d->use));
    }

    public function for(NotificationChannel $channel): ?ChannelDecision
    {
        foreach ($this->decisions as $decision) {
            if ($decision->channel === $channel) {
                return $decision;
            }
        }

        return null;
    }
}
