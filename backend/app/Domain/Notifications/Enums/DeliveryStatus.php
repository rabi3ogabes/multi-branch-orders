<?php

namespace App\Domain\Notifications\Enums;

/**
 * Where one logged send stands. Provider webhooks move sent → delivered → read, or → failed.
 * Skipped: the router decided not to use this channel (the reason says why).
 */
enum DeliveryStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
