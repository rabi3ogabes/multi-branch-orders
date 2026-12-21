<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Widgets\BranchOrdersBoard;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * Any branch's own dashboard, for whoever looks after several: HQ picks
 * any branch of the company, a brand manager any branch of their brands.
 * A branch manager's home dashboard already is their branch's, so the
 * menu offers this page only to viewers with more than one branch.
 */
class BranchDashboard extends Page
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Operations;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = -1;

    protected static ?string $slug = 'branch-dashboard';

    protected string $view = 'filament.pages.branch-dashboard';

    public static function canAccess(): bool
    {
        return BranchOrdersBoard::canView();
    }

    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        return self::canAccess() && $user instanceof User && ! BranchOrdersBoard::isBranchViewer($user);
    }

    public static function getNavigationLabel(): string
    {
        return __('branch_board.nav');
    }

    public function getTitle(): string|Htmlable
    {
        return __('branch_board.title');
    }

    public function getSubheading(): string
    {
        return __('branch_board.subheading');
    }
}
