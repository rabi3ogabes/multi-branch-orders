<?php

namespace App\Domain\Marketing\Campaigns;

use Carbon\CarbonImmutable;

/**
 * SendPolicy's answer: go ahead (no outcome), or the outcome that stops the
 * message. Quiet hours also say when to try again (UTC).
 */
final readonly class PolicyVerdict
{
    public function __construct(
        public ?SendOutcome $outcome = null,
        public ?CarbonImmutable $retryAt = null,
    ) {}

    public static function proceed(): self
    {
        return new self;
    }

    public function allowed(): bool
    {
        return $this->outcome === null;
    }
}
