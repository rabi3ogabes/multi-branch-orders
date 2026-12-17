<?php

use App\Domain\Analytics\Reports\Export\ReportExporter;
use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Analytics\Reports\Sales\SalesByBranch;
use App\Domain\Analytics\Reports\Support\ReportResult;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\Analytics\Reports\ReportWorld;

uses(RefreshDatabase::class);

/**
 * Every sheet of an XLSX file, read back with OpenSpout.
 *
 * @return array<string, list<list<mixed>>>
 */
function readXlsx(string $path): array
{
    $reader = new Reader;
    $reader->open($path);
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
        $sheets[$sheet->getName()] = $rows;
    }
    $reader->close();

    return $sheets;
}

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-16 10:00:00');
    $this->w = ReportWorld::build();
    $this->report = app(SalesByBranch::class)->build(ReportFilter::forCompany($this->w->kit->company->id, ReportWorld::FROM, ReportWorld::TO));
    $this->exporter = app(ReportExporter::class);
    $this->path = fn (string $ext) => $this->exporter->temporaryPath($ext);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('exports CSV with localized headers, a currency column and money in major units', function () {
    $path = ($this->path)('csv');
    $this->exporter->csv($this->report, $path);
    $content = (string) file_get_contents($path);
    @unlink($path);

    expect(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue();
    $lines = array_map('str_getcsv', preg_split('/\r?\n/', trim(substr($content, 3))) ?: []);

    expect($lines[0])->toBe(['Branch', 'Currency', 'Orders', 'Delivered', 'Cancelled', 'Revenue', 'Discounts', 'Delivery fees', 'Avg order', 'Share %'])
        ->and($lines)->toHaveCount(1 + count($this->report->rows) + 1);

    $east = collect($lines)->first(fn (array $line) => $line[0] === 'East');
    expect($east)->toBe(['East', 'SAR', '2', '1', '1', '80', '0', '10', '80', (string) round(8000 * 100 / 29200, 1)]);

    $total = end($lines);
    expect($total[0])->toBe('Total')
        ->and((float) $total[5])->toBe(292.0)
        ->and((int) $total[2])->toBe(9);
});

it('exports XLSX that reads back with the same figures, plus an About sheet', function () {
    $path = ($this->path)('xlsx');
    $this->exporter->xlsx([$this->report], $path);
    $sheets = readXlsx($path);
    @unlink($path);

    expect(array_keys($sheets))->toBe(['Sales by branch', 'About']);
    $rows = $sheets['Sales by branch'];
    expect($rows[0][0])->toBe('Branch')
        ->and($rows[0][1])->toBe('Currency');

    $north = collect($rows)->first(fn (array $row) => $row[0] === $this->w->kit->north->name_en);
    expect($north[1])->toBe('SAR')
        ->and($north[2])->toBe(5)
        ->and((float) $north[5])->toBe(162.0)
        ->and(end($rows)[0])->toBe('Total')
        ->and((float) end($rows)[5])->toBe(292.0);

    $about = collect($sheets['About'])->mapWithKeys(fn (array $row) => [$row[0] => $row[1]]);
    expect($about['Report'])->toBe('Sales by branch')
        ->and($about['Period'])->toBe('2026-12-07 → 2026-12-13');
});

it('writes Arabic labels when the locale is Arabic', function () {
    app()->setLocale('ar');
    $report = app(SalesByBranch::class)->build($this->report->filter);
    $path = ($this->path)('xlsx');
    $this->exporter->xlsx([$report], $path);
    $sheets = readXlsx($path);
    @unlink($path);

    $rows = $sheets['المبيعات حسب الفرع'];
    expect($rows[0][0])->toBe('الفرع')->and(end($rows)[0])->toBe('الإجمالي');
    app()->setLocale('en');
});

it('names one sheet per report in a workbook and keeps empty values empty', function () {
    $empty = new ReportResult('sales_branch', $this->report->filter, $this->report->columns, [], null, 'SAR');
    $path = ($this->path)('xlsx');
    $this->exporter->xlsx([$this->report, $empty], $path);
    $sheets = readXlsx($path);
    @unlink($path);

    expect(array_keys($sheets))->toBe(['Sales by branch', 'Sales by branch 2', 'About'])
        ->and($sheets['Sales by branch 2'])->toHaveCount(1)
        ->and($this->exporter->fileName($this->report, 'csv'))->toBe('sales-branch_2026-12-07_2026-12-13.csv');
});
