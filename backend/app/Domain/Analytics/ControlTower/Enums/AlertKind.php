<?php

namespace App\Domain\Analytics\ControlTower\Enums;

/** What a control tower alert is about. */
enum AlertKind: string
{
    /** An order still unaccepted after the manager-escalation delay. */
    case Unaccepted = 'unaccepted';
    /** An accepted order still in the kitchen well past its predicted ready time. */
    case SlaBreach = 'sla_breach';
    /** A drive-thru car checked in at the window and still waiting for its order. */
    case CarWaiting = 'car_waiting';
    /** A delivery out of the kitchen, well past its promised time. */
    case LateDelivery = 'late_delivery';
    /** A customer rated an order at or below the low-stars line. */
    case LowRating = 'low_rating';
    /** The overload guard paused a branch. */
    case BranchPaused = 'branch_paused';
    /** Anomaly: a branch rejects or loses far more orders than usual. */
    case RejectionSpike = 'rejection_spike';
    /** Anomaly: a branch's recent food rating fell well below its baseline. */
    case RatingDrop = 'rating_drop';
    /** Anomaly: a driver ran late again and again in a short window. */
    case DriverDelays = 'driver_delays';
    /** Ops: many queued jobs failed in a short window (company-wide, HQ only). */
    case QueueFailures = 'queue_failures';
    /** Ops: the scheduler's heartbeat went stale (company-wide, HQ only). */
    case SchedulerStale = 'scheduler_stale';

    public function isAnomaly(): bool
    {
        return in_array($this, [self::RejectionSpike, self::RatingDrop, self::DriverDelays], true);
    }

    public function label(?string $locale = null): string
    {
        return __('control_tower.kinds.'.$this->value, [], $locale);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Unaccepted => 'heroicon-m-bell-alert',
            self::SlaBreach => 'heroicon-m-clock',
            self::CarWaiting => 'heroicon-m-truck',
            self::LateDelivery => 'heroicon-m-map-pin',
            self::LowRating => 'heroicon-m-star',
            self::BranchPaused => 'heroicon-m-pause-circle',
            self::RejectionSpike => 'heroicon-m-arrow-trending-up',
            self::RatingDrop => 'heroicon-m-arrow-trending-down',
            self::DriverDelays => 'heroicon-m-truck',
            self::QueueFailures => 'heroicon-m-exclamation-triangle',
            self::SchedulerStale => 'heroicon-m-clock',
        };
    }
}
