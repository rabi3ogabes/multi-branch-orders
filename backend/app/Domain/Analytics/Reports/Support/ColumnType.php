<?php

namespace App\Domain\Analytics\Reports\Support;

/**
 * How a report column is shown and exported.
 *
 * - Money: integer minor units in the report; major-unit decimals in exports,
 *   next to a currency column.
 * - Percent: 0–100 with one decimal.
 * - Minutes / Decimal: one decimal.
 */
enum ColumnType: string
{
    case Text = 'text';
    case Integer = 'integer';
    case Money = 'money';
    case Percent = 'percent';
    case Minutes = 'minutes';
    case Decimal = 'decimal';

    public function isNumeric(): bool
    {
        return $this !== self::Text;
    }
}
