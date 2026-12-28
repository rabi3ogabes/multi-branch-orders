<?php

namespace App\Domain\Branches\Phones;

use Carbon\CarbonImmutable;

/** One phone or tablet signed in to the restaurant app for a branch. */
final readonly class BranchPhone
{
    public function __construct(
        public string $userName,
        public ?string $version,
        public ?CarbonImmutable $seenAt,
        public PhoneState $state,
        /** The app is running now: it asks for the branch's orders every minute. */
        public bool $open,
        /** Older than the version order alerts are reliable on. */
        public bool $outdated,
    ) {}
}
