<?php

namespace App\Domain\Drivers\Enums;

/** Driver cash ledger entries. Amounts are signed: collected +, handed in −. */
enum CashEntryType: string
{
    case CodCollected = 'cod_collected';
    case HandedIn = 'handed_in';
    case Adjustment = 'adjustment';
}
