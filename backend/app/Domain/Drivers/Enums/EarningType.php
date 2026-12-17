<?php

namespace App\Domain\Drivers\Enums;

/** The parts of a trip's pay, one driver_earnings row each. */
enum EarningType: string
{
    case Base = 'base';
    case Distance = 'distance';
    case PerOrder = 'per_order';
    case PeakBonus = 'peak_bonus';
    case Adjustment = 'adjustment';
}
