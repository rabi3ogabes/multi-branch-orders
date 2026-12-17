<?php

namespace App\Domain\Dispatch\Enums;

/** The single context button the driver app shows for a trip. */
enum NextAction: string
{
    case ArriveBranch = 'arrive_branch';
    case WaitReady = 'wait_ready';
    case Pickup = 'pickup';
    case ArriveCustomer = 'arrive_customer';
    case Deliver = 'deliver';
    case Done = 'done';
}
