<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/** The admin's home: today's figures for what this manager looks after. */
class Dashboard extends BaseDashboard
{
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
