<?php

namespace App\Filament\Widgets;

use App\Domain\Analytics\ControlTower\KpiRow;
use App\Filament\Pages\BranchDashboard;
use Filament\Widgets\Widget;

/** Today's branches, best first by revenue, with live and late orders. */
class BranchLeaderboard extends Widget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.branch-leaderboard';

    protected int|string|array $columnSpan = ['default' => 1, 'xl' => 1];

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        return DashboardFigures::canView();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $rows = DashboardFigures::snapshot()->branches ?? [];
        usort($rows, fn (KpiRow $a, KpiRow $b): int => [$b->figures->revenue, $b->figures->ordersToday] <=> [$a->figures->revenue, $a->figures->ordersToday]);
        $top = max([1, ...array_map(fn (KpiRow $r): int => $r->figures->revenue, $rows)]);

        return [
            'rows' => array_map(fn (KpiRow $row): array => [
                'name' => $row->name(),
                'orders' => $row->figures->ordersToday,
                'revenue' => DashboardFigures::money($row->figures->revenue),
                'share' => (int) round(100 * $row->figures->revenue / $top),
                'live' => $row->figures->active,
                'late' => $row->figures->late,
                'status' => $row->status?->value,
                'url' => BranchDashboard::getUrl(['branch' => $row->id]),
            ], array_slice($rows, 0, 8)),
        ];
    }
}
