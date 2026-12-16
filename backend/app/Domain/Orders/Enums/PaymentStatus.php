<?php

namespace App\Domain\Orders\Enums;

enum PaymentStatus: string
{
    /** Nothing collected yet (cash until handover). */
    case Pending = 'pending';
    /** Card held, captured when the order is delivered. */
    case Authorized = 'authorized';
    case Paid = 'paid';
    /** Hold released before capture. */
    case Voided = 'voided';
    case Refunded = 'refunded';
    case Failed = 'failed';
}
