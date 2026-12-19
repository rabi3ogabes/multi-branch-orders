<?php

namespace App\Filament\Pages;

use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Reports\NotificationCostReport;
use App\Domain\Notifications\Reports\NotificationLogAccess;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * What notifications cost: totals, per channel, WhatsApp per pricing
 * category and per day, over the last 7, 30 or 90 days. Traffic inside the
 * free customer service window shows as ~0. Scoped like the notification
 * log (HQ: company; managers: their branches).
 */
class NotificationCosts extends Page
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Insights;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.notification-costs';

    public const PERIODS = [7, 30, 90];

    public int $days = 30;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $panel = filament()->getPanel('admin');

        return $user instanceof User && $panel !== null && $user->canAccessPanel($panel);
    }

    public static function getNavigationLabel(): string
    {
        return __('notifications.admin.nav.costs');
    }

    public function getTitle(): string|Htmlable
    {
        return __('notifications.admin.costs.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('notifications.admin.costs.subheading');
    }

    public function setPeriod(int $days): void
    {
        $this->days = in_array($days, self::PERIODS, true) ? $days : 30;
    }

    /**
     * @return array{
     *     currency: string,
     *     totals: array{cost: int, sent: int, free: int, window_cost: int},
     *     channels: list<array{channel: string, sent: int, failed: int, skipped: int, cost: int}>,
     *     categories: list<array{category: string, sent: int, cost: int}>,
     *     days: list<array{day: string, sent: int, cost: int}>
     * }
     */
    public function report(): array
    {
        $user = auth()->user();
        $visible = app(NotificationLogAccess::class)->scope(NotificationLog::query(), $user instanceof User ? $user : null);
        $to = CarbonImmutable::now()->addDay()->startOfDay();

        return app(NotificationCostReport::class)->build($visible, $to->subDays($this->days), $to);
    }
}
