<?php

namespace App\Domain\Marketing\Campaigns;

use Carbon\CarbonImmutable;

/**
 * Everything SendPolicy decides on, gathered by SendGate.
 */
final readonly class SendFacts
{
    public function __construct(
        public CarbonImmutable $now,
        public bool $enabled,
        public bool $duplicate,
        public ?CarbonImmutable $lastSentAt,
        public int $cooldownHours,
        public string $timezone,
        public ?string $quietStart,
        public ?string $quietEnd,
        public bool $countsTowardCap,
        public int $sentThisWeek,
        public ?int $weeklyCap,
        public bool $pushAllowed,
        public bool $whatsappAllowed,
    ) {}
}
