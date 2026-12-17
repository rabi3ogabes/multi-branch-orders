<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Analytics\Reports\Support\Column;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Analytics\Reports\Support\OrderSource;
use App\Domain\Analytics\Reports\Support\ReportResult;
use App\Domain\Analytics\Reports\Support\ReportSettings;
use App\Domain\Analytics\Reports\Support\Stats;
use App\Domain\Orders\Models\Order;

/**
 * How well prep times are predicted, per branch. Counts every order placed
 * in range that was accepted and marked ready (it has `actual_prep_min`),
 * whatever happened after (a later cancellation does not undo the kitchen's
 * work).
 *
 * - predicted: `predicted_prep_min`, the prediction set at acceptance;
 * - actual: `actual_prep_min`, accepted → marked ready;
 * - error = actual − predicted (minutes);
 * - MAE: mean of |error|; bias: mean of error (positive = slower than
 *   predicted);
 * - within tolerance: share of orders with |error| ≤
 *   reports.prep_tolerance_minutes (default 5);
 * - late: share with error > that tolerance.
 */
final class PrepTimeAccuracy implements Report
{
    public function __construct(
        private readonly OrderSource $source,
        private readonly ReportSettings $settings,
    ) {}

    public function key(): string
    {
        return 'prep_accuracy';
    }

    public function build(ReportFilter $filter): ReportResult
    {
        $tolerance = $this->settings->prepTolerance($filter->companyId);
        $names = Names::branches($filter->branchIds);

        /** @var array<int, list<array{0: int, 1: int}>> $samples branch → [predicted, actual] */
        $samples = [];
        $this->source->query($filter)
            ->whereNotNull('orders.accepted_at')
            ->whereNotNull('orders.actual_prep_min')
            ->select(['id', 'branch_id', 'predicted_prep_min', 'actual_prep_min'])
            ->lazyById(1000, 'id')
            ->each(function (Order $order) use (&$samples) {
                $samples[$order->branch_id][] = [$order->predicted_prep_min, (int) $order->actual_prep_min];
            });

        $rows = [];
        $all = [];
        foreach ($names as $branchId => $name) {
            $branchSamples = $samples[$branchId] ?? [];
            $all = [...$all, ...$branchSamples];
            $rows[] = ['branch' => $name, ...$this->measure($branchSamples, $tolerance)];
        }

        return new ReportResult(
            key: $this->key(),
            filter: $filter,
            columns: [
                Column::text('branch'), Column::int('measured'), Column::minutes('avg_predicted'), Column::minutes('avg_actual'),
                Column::minutes('mae'), Column::minutes('bias'), Column::percent('within_tolerance'), Column::percent('late_share'),
            ],
            rows: $rows,
            totals: ['branch' => Names::total(), ...$this->measure($all, $tolerance)],
            currency: $filter->currency,
            chart: ['label' => 'branch', 'value' => 'mae'],
        );
    }

    /**
     * @param  list<array{0: int, 1: int}>  $samples
     * @return array{measured: int, avg_predicted: float|null, avg_actual: float|null, mae: float|null, bias: float|null, within_tolerance: float|null, late_share: float|null}
     */
    public function measure(array $samples, int $tolerance): array
    {
        $errors = array_map(fn (array $s) => $s[1] - $s[0], $samples);

        return [
            'measured' => count($samples),
            'avg_predicted' => Stats::avg(array_column($samples, 0)),
            'avg_actual' => Stats::avg(array_column($samples, 1)),
            'mae' => Stats::avg(array_map('abs', $errors), 2),
            'bias' => Stats::avg($errors, 2),
            'within_tolerance' => Stats::pct(count(array_filter($errors, fn (int $e) => abs($e) <= $tolerance)), count($errors)),
            'late_share' => Stats::pct(count(array_filter($errors, fn (int $e) => $e > $tolerance)), count($errors)),
        ];
    }
}
