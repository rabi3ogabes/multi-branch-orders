<?php

namespace App\Domain\Marketing\Campaigns;

use Carbon\CarbonImmutable;

/**
 * The rules that keep marketing from becoming spam. Pure: same facts, same
 * verdict. Checked in this order, the first that fails wins:
 *
 *   1. disabled     the campaign is switched off
 *   2. duplicate    this dedupe key already went to this customer
 *   3. cooldown     the campaign reached them less than cooldown_hours ago
 *   4. quiet hours  local time (branch, else company) is inside the quiet
 *                   window → deferred to the window's end
 *   5. capped       the weekly marketing cap is used up (only triggers that
 *                   count toward it; rating requests do not)
 *   6. opted out    neither marketing push nor WhatsApp offers allowed
 */
final class SendPolicy
{
    public function evaluate(SendFacts $facts): PolicyVerdict
    {
        if (! $facts->enabled) {
            return new PolicyVerdict(SendOutcome::Disabled);
        }
        if ($facts->duplicate) {
            return new PolicyVerdict(SendOutcome::Duplicate);
        }
        if ($this->inCooldown($facts->lastSentAt, $facts->cooldownHours, $facts->now)) {
            return new PolicyVerdict(SendOutcome::Cooldown);
        }

        $quietEnd = $this->quietHoursEnd($facts->now, $facts->timezone, $facts->quietStart, $facts->quietEnd);
        if ($quietEnd !== null) {
            return new PolicyVerdict(SendOutcome::QuietHours, $quietEnd);
        }

        if ($facts->countsTowardCap && $this->capReached($facts->sentThisWeek, $facts->weeklyCap)) {
            return new PolicyVerdict(SendOutcome::Capped);
        }
        if (! $facts->pushAllowed && ! $facts->whatsappAllowed) {
            return new PolicyVerdict(SendOutcome::OptedOut);
        }

        return PolicyVerdict::proceed();
    }

    public function inCooldown(?CarbonImmutable $lastSentAt, int $cooldownHours, CarbonImmutable $now): bool
    {
        return $cooldownHours > 0
            && $lastSentAt !== null
            && $lastSentAt->greaterThan($now->subHours($cooldownHours));
    }

    /** A null cap means no cap; 0 means no marketing at all. */
    public function capReached(int $sentThisWeek, ?int $weeklyCap): bool
    {
        return $weeklyCap !== null && $sentThisWeek >= $weeklyCap;
    }

    /**
     * When the quiet window that `now` falls in ends (UTC), or null outside
     * it. Times are local "HH:MM"; a window may cross midnight (23:00–09:00).
     * Equal or missing ends mean no quiet hours.
     */
    public function quietHoursEnd(CarbonImmutable $now, string $timezone, ?string $start, ?string $end): ?CarbonImmutable
    {
        $from = self::minutes($start);
        $until = self::minutes($end);
        if ($from === null || $until === null || $from === $until) {
            return null;
        }

        $local = $now->setTimezone($timezone);
        $minute = $local->hour * 60 + $local->minute;
        $endToday = $local->startOfDay()->addMinutes($until);

        if ($from < $until) {
            $quiet = $minute >= $from && $minute < $until;

            return $quiet ? $endToday->utc() : null;
        }

        if ($minute >= $from) {
            return $endToday->addDay()->utc();
        }

        return $minute < $until ? $endToday->utc() : null;
    }

    private static function minutes(?string $time): ?int
    {
        if ($time === null || preg_match('/^(\d{1,2}):(\d{2})/', $time, $m) !== 1) {
            return null;
        }

        $hours = (int) $m[1];
        $minutes = (int) $m[2];

        return $hours > 23 || $minutes > 59 ? null : $hours * 60 + $minutes;
    }
}
