<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\BranchOrdersBoard;
use App\Models\User;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Widgets\WidgetConfiguration;

/**
 * The admin's home: today's figures for what this manager looks after. A
 * branch manager's home is their branch's own board: its state, today's
 * numbers and every order in its status.
 */
class Dashboard extends BaseDashboard
{
    /** @return array<class-string|WidgetConfiguration> */
    public function getWidgets(): array
    {
        $user = auth()->user();
        if ($user instanceof User && BranchOrdersBoard::isBranchViewer($user)) {
            return [BranchOrdersBoard::class];
        }

        return array_values(array_filter(parent::getWidgets(), fn (string|WidgetConfiguration $widget): bool => $widget !== BranchOrdersBoard::class));
    }

    public function getTitle(): string
    {
        return __('admin_dashboard.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin_dashboard.title');
    }

    /** @return int|array<string, int> */
    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 3];
    }
}
