<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Analytics\Reports\Support\ReportResult;

/**
 * One report: rows and a totals row for a filter. Every implementation
 * documents exactly which orders it counts and how each figure is made.
 */
interface Report
{
    /** The catalog key (reports.reports.{key} holds its title and description). */
    public function key(): string;

    public function build(ReportFilter $filter): ReportResult;
}
