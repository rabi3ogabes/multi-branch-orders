<?php

namespace App\Filament\Widgets;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Phones\BranchPhone;
use App\Domain\Branches\Phones\BranchPhones;
use App\Domain\Branches\Phones\PhoneState;
use App\Domain\Branding\PrintKit;
use App\Filament\Pages\BranchDashboard;
use Filament\Widgets\Widget;

/**
 * Which phones ring for each branch: signed in or not, app version, last
 * seen. Branches where an order could go unheard come first.
 */
class BranchPhonesPanel extends Widget
{
    private const SHOWN = 9;

    private const PHONES_SHOWN = 3;

    protected static ?int $sort = 3;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.branch-phones';

    protected int|string|array $columnSpan = 'full';

    public bool $showAll = false;

    public static function canView(): bool
    {
        return DashboardFigures::canView();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $branches = Branch::withoutGlobalScopes()
            ->with(['brand' => fn ($q) => $q->withoutGlobalScopes()])
            ->whereIn('id', DashboardFigures::scope()->branchIds ?? [])
            ->where('is_active', true)
            ->get();
        $phones = app(BranchPhones::class)->forBranches(array_values($branches->map(fn (Branch $b): int => $b->id)->all()));

        $rows = $branches
            ->map(function (Branch $branch) use ($phones): array {
                $list = $phones[$branch->id] ?? [];

                return [
                    'id' => $branch->id,
                    'name' => (string) $branch->localized('name'),
                    'brand' => (string) $branch->brand->localized('name'),
                    'state' => PhoneState::best(array_map(fn (BranchPhone $p): PhoneState => $p->state, $list)),
                    'phones' => array_slice($list, 0, self::PHONES_SHOWN),
                    'more' => max(0, count($list) - self::PHONES_SHOWN),
                    'url' => BranchDashboard::getUrl(['branch' => $branch->id]),
                ];
            })
            ->sort(fn (array $a, array $b): int => [$b['state']->rank(), $a['brand'], $a['name']] <=> [$a['state']->rank(), $b['brand'], $b['name']])
            ->values();

        return [
            'rows' => $this->showAll ? $rows : $rows->take(self::SHOWN),
            'total' => $rows->count(),
            'hidden' => $this->showAll ? 0 : max(0, $rows->count() - self::SHOWN),
            'attention' => $rows->filter(fn (array $row): bool => $row['state']->needsAttention())->count(),
            'timezone' => DashboardFigures::timezone(),
            'minVersion' => BranchPhones::minVersion(),
            'downloadUrl' => BranchPhones::downloadUrl(),
            'qr' => app(PrintKit::class)->svg(BranchPhones::downloadUrl(), logoSpace: false),
        ];
    }
}
