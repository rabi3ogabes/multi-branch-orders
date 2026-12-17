<?php

namespace App\Domain\Marketing\Triggers;

use Carbon\CarbonImmutable;

/**
 * An automatic campaign trigger: decides who should hear what, and when,
 * then hands each message to MarketingSender (which owns dedupe, cooldowns,
 * quiet hours, the weekly cap and opt-outs).
 */
interface Trigger
{
    /** @return int messages sent */
    public function run(?CarbonImmutable $now = null): int;
}
