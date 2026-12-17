<?php

namespace App\Domain\Branches\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Weekly opening hours with date exceptions, evaluated in the branch's timezone.
 *
 * Weekly format: `{"mon": [["09:00","15:00"], ["18:00","02:00"]], "tue": [], ...}`.
 * An interval whose close is not after its open runs past midnight
 * (["18:00","02:00"] closes at 2am the next day). A missing or empty day is closed.
 *
 * Exceptions (holidays, special days) replace the weekly hours for one local
 * date: `['2026-12-25' => []]` closed all day, or `['2026-03-30' => [["16:00","23:59"]]]`.
 */
final class OpeningHours
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /**
     * @param  array<string, list<array{0: string, 1: string}>>  $weekly
     * @param  array<string, list<array{0: string, 1: string}>>  $exceptions  keyed by Y-m-d
     */
    public function __construct(
        private readonly array $weekly,
        private readonly array $exceptions,
        private readonly string $timezone,
    ) {}

    public function isOpenAt(CarbonInterface $moment): bool
    {
        return $this->intervalAt($moment) !== null;
    }

    /**
     * When the current opening period ends, or null if closed now.
     */
    public function closesAt(CarbonInterface $moment): ?CarbonImmutable
    {
        return $this->intervalAt($moment)[1] ?? null;
    }

    /**
     * The next moment the branch opens after $moment (looks two weeks ahead).
     * Null if it is open right now or has no hours at all in that window.
     */
    public function nextOpening(CarbonInterface $moment): ?CarbonImmutable
    {
        if ($this->isOpenAt($moment)) {
            return null;
        }

        $local = CarbonImmutable::instance($moment)->setTimezone($this->timezone);
        for ($offset = 0; $offset <= 14; $offset++) {
            $day = $local->startOfDay()->addDays($offset);
            foreach ($this->intervalsFor($day) as [$open]) {
                if ($open->greaterThan($local)) {
                    return $open;
                }
            }
        }

        return null;
    }

    /**
     * The first opening on a later business day than $moment's: "closed for
     * today" and "out of stock until tomorrow" both end here. The business
     * day of a moment inside a past-midnight interval is the day it opened.
     * Falls back to the next local midnight when no hours are set.
     */
    public function nextDayOpening(CarbonInterface $moment): CarbonImmutable
    {
        $local = CarbonImmutable::instance($moment)->setTimezone($this->timezone);
        $businessDay = ($this->intervalAt($moment)[0] ?? $local)->startOfDay();

        for ($offset = 1; $offset <= 14; $offset++) {
            $opening = $this->intervalsFor($businessDay->addDays($offset))[0][0] ?? null;
            if ($opening !== null && $opening->greaterThan($local)) {
                return $opening;
            }
        }

        return $local->startOfDay()->addDay();
    }

    /**
     * Validates a weekly or exception hours map and returns error messages
     * (empty when valid). Used by the admin forms.
     *
     * @return list<string>
     */
    public static function validate(mixed $hours, bool $exceptions = false): array
    {
        if (! is_array($hours)) {
            return ['Hours must be an object of days.'];
        }

        $errors = [];
        foreach ($hours as $key => $intervals) {
            $validKey = $exceptions
                ? (is_string($key) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $key) === 1)
                : in_array($key, self::DAYS, true);
            if (! $validKey) {
                $errors[] = "Unknown day [{$key}].";

                continue;
            }
            if (! is_array($intervals)) {
                $errors[] = "[{$key}] must be a list of [open, close] pairs.";

                continue;
            }
            foreach ($intervals as $interval) {
                if (! is_array($interval) || count($interval) !== 2
                    || ! self::isTime($interval[0] ?? null) || ! self::isTime($interval[1] ?? null)) {
                    $errors[] = "[{$key}] has an invalid interval; use [\"HH:MM\", \"HH:MM\"].";
                }
            }
        }

        return $errors;
    }

    /**
     * The interval containing $moment, as [open, close] in local time.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private function intervalAt(CarbonInterface $moment): ?array
    {
        $local = CarbonImmutable::instance($moment)->setTimezone($this->timezone);

        // Yesterday's past-midnight intervals can still be running.
        foreach ([$local->startOfDay()->subDay(), $local->startOfDay()] as $day) {
            foreach ($this->intervalsFor($day) as $interval) {
                if ($local->greaterThanOrEqualTo($interval[0]) && $local->lessThan($interval[1])) {
                    return $interval;
                }
            }
        }

        return null;
    }

    /**
     * Concrete intervals that start on a local calendar day, sorted by open time.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function intervalsFor(CarbonImmutable $day): array
    {
        $date = $day->format('Y-m-d');
        $raw = array_key_exists($date, $this->exceptions)
            ? $this->exceptions[$date]
            : ($this->weekly[strtolower($day->format('D'))] ?? []);

        $intervals = [];
        foreach ($raw as [$open, $close]) {
            $start = $this->at($day, $open);
            $end = $this->at($day, $close);
            if ($end->lessThanOrEqualTo($start)) {
                $end = $end->addDay();
            }
            $intervals[] = [$start, $end];
        }

        usort($intervals, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $intervals;
    }

    private function at(CarbonImmutable $day, string $time): CarbonImmutable
    {
        if (! self::isTime($time)) {
            throw new InvalidArgumentException("Invalid time [{$time}].");
        }
        [$hour, $minute] = array_map('intval', explode(':', $time));

        // setTime on the local day keeps DST transitions correct.
        return $day->setTime($hour, $minute);
    }

    private static function isTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$|^24:00$/', $value) === 1;
    }
}
