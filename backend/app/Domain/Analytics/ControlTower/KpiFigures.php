<?php

namespace App\Domain\Analytics\ControlTower;

/**
 * The live KPIs of one branch, brand or the whole view. Counters only, so
 * figures add up exactly from branches to brands to the company; averages
 * and percentages are derived on read.
 *
 * - active: orders not finished yet;
 * - late: active orders past their promised time;
 * - unaccepted: placed and still waiting for "accept";
 * - driversOnline / driversBusy: online (available or on a trip) and on a
 *   trip; per branch, busy counts drivers on that branch's open trips and
 *   online is not tracked (drivers are a company-wide pool);
 * - accepted / acceptSeconds: orders accepted today and the seconds they
 *   waited (from pending_since, else creation);
 * - delivered / onTime: orders delivered today with a promised time, and
 *   those delivered by it;
 * - ordersToday / revenue: orders placed today, and the total in minor units
 *   of those not rejected, cancelled, failed or refunded.
 * "Today" is the branch's own calendar day.
 */
final readonly class KpiFigures
{
    public function __construct(
        public int $active = 0,
        public int $late = 0,
        public int $unaccepted = 0,
        public ?int $driversOnline = null,
        public int $driversBusy = 0,
        public int $accepted = 0,
        public int $acceptSeconds = 0,
        public int $delivered = 0,
        public int $onTime = 0,
        public int $ordersToday = 0,
        public int $revenue = 0,
    ) {}

    public function avgAcceptSeconds(): ?int
    {
        return $this->accepted === 0 ? null : (int) round($this->acceptSeconds / $this->accepted);
    }

    public function onTimePercent(): ?float
    {
        return $this->delivered === 0 ? null : round($this->onTime * 100 / $this->delivered, 1);
    }

    public function plus(self $other): self
    {
        return new self(
            active: $this->active + $other->active,
            late: $this->late + $other->late,
            unaccepted: $this->unaccepted + $other->unaccepted,
            driversOnline: $this->driversOnline === null && $other->driversOnline === null ? null : (int) $this->driversOnline + (int) $other->driversOnline,
            driversBusy: $this->driversBusy + $other->driversBusy,
            accepted: $this->accepted + $other->accepted,
            acceptSeconds: $this->acceptSeconds + $other->acceptSeconds,
            delivered: $this->delivered + $other->delivered,
            onTime: $this->onTime + $other->onTime,
            ordersToday: $this->ordersToday + $other->ordersToday,
            revenue: $this->revenue + $other->revenue,
        );
    }

    public function withDrivers(int $online, int $busy): self
    {
        return new self(
            active: $this->active,
            late: $this->late,
            unaccepted: $this->unaccepted,
            driversOnline: $online,
            driversBusy: $busy,
            accepted: $this->accepted,
            acceptSeconds: $this->acceptSeconds,
            delivered: $this->delivered,
            onTime: $this->onTime,
            ordersToday: $this->ordersToday,
            revenue: $this->revenue,
        );
    }
}
