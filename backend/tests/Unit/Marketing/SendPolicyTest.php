<?php

use App\Domain\Marketing\Campaigns\PolicyVerdict;
use App\Domain\Marketing\Campaigns\SendFacts;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Campaigns\SendPolicy;
use Carbon\CarbonImmutable;

function facts(array $overrides = []): SendFacts
{
    return new SendFacts(...[
        'now' => CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'), // 12:00 in Riyadh
        'enabled' => true,
        'duplicate' => false,
        'lastSentAt' => null,
        'cooldownHours' => 24,
        'timezone' => 'Asia/Riyadh',
        'quietStart' => '23:00',
        'quietEnd' => '09:00',
        'countsTowardCap' => true,
        'sentThisWeek' => 0,
        'weeklyCap' => 3,
        'pushAllowed' => true,
        'whatsappAllowed' => false,
        ...$overrides,
    ]);
}

beforeEach(fn () => $this->policy = new SendPolicy);

it('lets a clean message through', function () {
    $verdict = $this->policy->evaluate(facts());

    expect($verdict->outcome)->toBeNull()
        ->and($verdict)->toEqual(PolicyVerdict::proceed())
        ->and($verdict->allowed())->toBeTrue();
});

it('checks in a fixed order: disabled, duplicate, cooldown, quiet hours, cap, opt-out', function () {
    $all = [
        'enabled' => false, 'duplicate' => true, 'lastSentAt' => CarbonImmutable::parse('2026-12-17 08:00:00', 'UTC'),
        'now' => CarbonImmutable::parse('2026-12-17 21:00:00', 'UTC'), 'sentThisWeek' => 3, 'pushAllowed' => false,
    ];
    $order = [
        'enabled' => SendOutcome::Disabled, 'duplicate' => SendOutcome::Duplicate, 'lastSentAt' => SendOutcome::Cooldown,
        'now' => SendOutcome::QuietHours, 'sentThisWeek' => SendOutcome::Capped, 'pushAllowed' => SendOutcome::OptedOut,
    ];

    $remaining = $all;
    foreach ($order as $key => $outcome) {
        expect($this->policy->evaluate(facts($remaining))->outcome)->toBe($outcome);
        unset($remaining[$key]);
    }
    expect($this->policy->evaluate(facts($remaining))->outcome)->toBeNull();
});

it('counts the cooldown in hours, and treats 0 as none', function () {
    $now = CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC');

    expect($this->policy->inCooldown($now->subHours(23), 24, $now))->toBeTrue()
        ->and($this->policy->inCooldown($now->subHours(24), 24, $now))->toBeFalse()
        ->and($this->policy->inCooldown($now->subMinute(), 0, $now))->toBeFalse()
        ->and($this->policy->inCooldown(null, 24, $now))->toBeFalse();
});

it('caps only what counts toward the cap', function () {
    expect($this->policy->capReached(3, 3))->toBeTrue()
        ->and($this->policy->capReached(2, 3))->toBeFalse()
        ->and($this->policy->capReached(99, null))->toBeFalse()
        ->and($this->policy->capReached(0, 0))->toBeTrue()
        ->and($this->policy->evaluate(facts(['sentThisWeek' => 9, 'countsTowardCap' => false]))->outcome)->toBeNull();
});

it('lets WhatsApp alone carry the message', function () {
    expect($this->policy->evaluate(facts(['pushAllowed' => false, 'whatsappAllowed' => true]))->outcome)->toBeNull();
});

it('defers quiet hours to their end, across midnight, in local time', function () {
    $end = fn (string $utc, ?string $start = '23:00', ?string $stop = '09:00', string $tz = 'Asia/Riyadh') => $this->policy
        ->quietHoursEnd(CarbonImmutable::parse($utc, 'UTC'), $tz, $start, $stop)?->toIso8601String();

    // 23:30 Riyadh → 09:00 next day (06:00 UTC).
    expect($end('2026-12-17 20:30:00'))->toBe('2026-12-18T06:00:00+00:00')
        // 02:00 Riyadh → 09:00 the same day.
        ->and($end('2026-12-17 23:00:00'))->toBe('2026-12-18T06:00:00+00:00')
        // 09:00 sharp is outside; 22:59 too.
        ->and($end('2026-12-17 06:00:00'))->toBeNull()
        ->and($end('2026-12-17 19:59:00'))->toBeNull()
        // A same-day window.
        ->and($end('2026-12-17 11:00:00', '13:00', '16:00'))->toBe('2026-12-17T13:00:00+00:00')
        ->and($end('2026-12-17 13:00:00', '13:00', '16:00'))->toBeNull()
        // Not configured, or empty.
        ->and($end('2026-12-17 20:30:00', null, null))->toBeNull()
        ->and($end('2026-12-17 20:30:00', '10:00', '10:00'))->toBeNull()
        // Another timezone: 23:30 in London is 23:30 UTC.
        ->and($end('2026-12-17 23:30:00', tz: 'Europe/London'))->toBe('2026-12-18T09:00:00+00:00');

    $verdict = $this->policy->evaluate(facts(['now' => CarbonImmutable::parse('2026-12-17 20:30:00', 'UTC')]));
    expect($verdict->outcome)->toBe(SendOutcome::QuietHours)
        ->and($verdict->retryAt?->toIso8601String())->toBe('2026-12-18T06:00:00+00:00')
        ->and($verdict->allowed())->toBeFalse();
});
