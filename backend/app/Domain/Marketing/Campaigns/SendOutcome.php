<?php

namespace App\Domain\Marketing\Campaigns;

enum SendOutcome: string
{
    case Sent = 'sent';
    case Disabled = 'disabled';      // campaign switched off
    case Duplicate = 'duplicate';    // dedupe key already used
    case Cooldown = 'cooldown';      // this campaign reached them too recently
    case Capped = 'capped';          // weekly marketing cap reached
    case QuietHours = 'quiet_hours'; // deferred: re-try after quiet hours end
    case OptedOut = 'opted_out';     // no marketing channel allowed
    case Unreachable = 'unreachable'; // no channel got through
}
