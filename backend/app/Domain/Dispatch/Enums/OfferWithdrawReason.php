<?php

namespace App\Domain\Dispatch\Enums;

/** Why an offer left the driver's screen (`offer.withdrawn`). */
enum OfferWithdrawReason: string
{
    case Expired = 'expired';
    case Taken = 'taken';
    case Cancelled = 'cancelled';
}
