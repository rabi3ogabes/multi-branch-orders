<?php

namespace App\Domain\Analytics\Reports\Export;

use App\Domain\Analytics\Reports\Support\ColumnType;
use App\Domain\Analytics\Reports\Support\ReportResult;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\WriterInterface;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Writes reports as CSV or XLSX with OpenSpout, streaming row by row.
 *
 * Layout (both formats): a header row of localized column labels, one row
 * per report row, then the totals row. Money columns hold major-unit
 * decimals (12.50, not 1250) and a currency column follows the first
 * column whenever the report has money. Empty values stay empty cells.
 * XLSX adds an "About" sheet with the title, period, scope and generation
 * time; a multi-report workbook (the automated e-mails) has one sheet per
 * report. CSV starts with a UTF-8 BOM so Excel reads Arabic correctly.
 */
final class ReportExporter
{
    public function csv(ReportResult $report, string $path): void
    {
        $writer = new CsvWriter;
        $writer->openToFile($path);
        $this->table($writer, $report);
        $writer->close();
    }

    /**
     * @param  list<ReportResult>  $reports  one sheet each, in order
     * @param  array<string, string>  $about  extra lines for the About sheet (label => value)
     */
    public function xlsx(array $reports, string $path, array $about = []): void
    {
        $writer = new XlsxWriter;
        $writer->setCreator((string) config('app.name'));
        $writer->openToFile($path);

        $used = [];
        foreach ($reports as $i => $report) {
            $sheet = $i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($this->sheetName($report->title(), $used));
            $this->table($writer, $report);
        }

        if ($reports !== []) {
            $first = $reports[0];
            $writer->addNewSheetAndMakeItCurrent()->setName($this->sheetName(__('reports.export.about'), $used));
            $bold = (new Style)->setFontBold();
            $lines = [
                __('reports.export.report') => count($reports) === 1 ? $first->title() : implode(', ', array_map(fn (ReportResult $r) => $r->title(), $reports)),
                __('reports.export.period') => $first->filter->from.' → '.$first->filter->to,
                __('reports.export.currency') => $first->currency,
                ...$about,
                __('reports.export.generated') => CarbonImmutable::now($first->filter->timezone)->format('Y-m-d H:i T'),
            ];
            foreach ($lines as $label => $value) {
                $writer->addRow(Row::fromValuesWithStyles([(string) $label, $value], null, [0 => $bold]));
            }
        }

        $writer->close();
    }

    /** A download of one report, built in a temporary file and streamed. */
    public function download(ReportResult $report, string $format): StreamedResponse
    {
        $format = $format === 'xlsx' ? 'xlsx' : 'csv';
        $path = $this->temporaryPath($format);
        $format === 'xlsx' ? $this->xlsx([$report], $path) : $this->csv($report, $path);

        return response()->streamDownload(function () use ($path) {
            readfile($path);
            @unlink($path);
        }, $this->fileName($report, $format), [
            'Content-Type' => $format === 'xlsx'
                ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                : 'text/csv; charset=UTF-8',
        ]);
    }

    public function fileName(ReportResult $report, string $extension): string
    {
        return str_replace('_', '-', $report->key).'_'.$report->filter->from.'_'.$report->filter->to.'.'.$extension;
    }

    public function temporaryPath(string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'report');
        if ($path === false) {
            $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'report'.bin2hex(random_bytes(6));
        }
        @unlink($path);

        return $path.'.'.$extension;
    }

    /**
     * The header labels, with the currency column when there is money.
     *
     * @return list<string>
     */
    public function headers(ReportResult $report): array
    {
        $labels = [];
        foreach ($report->columns as $i => $column) {
            $labels[] = $column->label();
            if ($i === 0 && $report->hasMoney()) {
                $labels[] = __('reports.columns.currency');
            }
        }

        return $labels;
    }

    /**
     * One row's cells as exported.
     *
     * @param  array<string, int|float|string|null>  $row
     * @return list<int|float|string|null>
     */
    public function cells(ReportResult $report, array $row): array
    {
        $cells = [];
        foreach ($report->columns as $i => $column) {
            $value = $row[$column->key] ?? null;
            $cells[] = match (true) {
                $value === null => null,
                $column->type === ColumnType::Money => round(((int) $value) / 100, 2),
                $column->type === ColumnType::Integer => (int) $value,
                $column->type === ColumnType::Text => (string) $value,
                default => (float) $value,
            };
            if ($i === 0 && $report->hasMoney()) {
                $cells[] = $report->currency;
            }
        }

        return $cells;
    }

    private function table(WriterInterface $writer, ReportResult $report): void
    {
        $bold = (new Style)->setFontBold();
        $writer->addRow(Row::fromValues($this->headers($report), $bold));
        foreach ($report->rows as $row) {
            $writer->addRow(Row::fromValues($this->cells($report, $row)));
        }
        if ($report->totals !== null) {
            $writer->addRow(Row::fromValues($this->cells($report, $report->totals), $bold));
        }
    }

    /** @param array<string, true> $used */
    private function sheetName(string $title, array &$used): string
    {
        $base = mb_substr(trim((string) preg_replace('/[\[\]:*?\/\\\\]/u', ' ', $title)), 0, 28) ?: 'Sheet';
        $name = $base;
        for ($n = 2; isset($used[mb_strtolower($name)]); $n++) {
            $name = $base.' '.$n;
        }
        $used[mb_strtolower($name)] = true;

        return $name;
    }
}
