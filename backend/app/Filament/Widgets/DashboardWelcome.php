<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\ControlTower;
use App\Filament\Pages\DriveThruWindow;
use App\Filament\Pages\Reports;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;

/**
 * The dashboard's opening band: a greeting, today's date, what this manager
 * looks after, and the screens used most.
 */
class DashboardWelcome extends Widget
{
    protected static ?int $sort = -10;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.dashboard-welcome';

    protected int|string|array $columnSpan = 'full';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $user = auth()->user();
        $now = CarbonImmutable::now(DashboardFigures::timezone())->settings(['locale' => app()->getLocale()]);
        $hour = (int) $now->format('G');
        $snapshot = DashboardFigures::canView() ? DashboardFigures::snapshot() : null;

        $links = array_values(array_filter([
            ControlTower::canAccess() ? ['label' => __('admin_dashboard.links.control_tower'), 'icon' => 'heroicon-m-globe-alt', 'url' => ControlTower::getUrl()] : null,
            DriveThruWindow::canAccess() ? ['label' => __('admin_dashboard.links.drive_thru'), 'icon' => 'heroicon-m-truck', 'url' => DriveThruWindow::getUrl()] : null,
            Reports::canAccess() ? ['label' => __('admin_dashboard.links.reports'), 'icon' => 'heroicon-m-chart-bar', 'url' => Reports::getUrl()] : null,
        ]));

        return [
            'greeting' => __('admin_dashboard.greeting.'.($hour < 12 ? 'morning' : ($hour < 18 ? 'afternoon' : 'evening')), [
                'name' => $user instanceof User ? strtok((string) $user->name, ' ') : '',
            ]),
            'date' => $now->translatedFormat('l, j F Y'),
            'scope' => $snapshot === null ? null : trans_choice('admin_dashboard.scope', count($snapshot->branches), [
                'brands' => count($snapshot->brands),
                'branches' => count($snapshot->branches),
            ]),
            'links' => $links,
        ];
    }
}
