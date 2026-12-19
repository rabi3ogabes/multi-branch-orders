<?php

namespace App\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Today at a glance, refreshed every 30 seconds: orders, revenue, live
 * orders, on-time deliveries, time to accept and drivers.
 */
class TodayStats extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = '30s';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return DashboardFigures::canView();
    }

    protected function getHeading(): ?string
    {
        return __('admin_dashboard.today.heading');
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        $snapshot = DashboardFigures::snapshot();
        if ($snapshot === null) {
            return [];
        }
        $t = $snapshot->totals;
        $trend = DashboardFigures::trend();
        $onTime = $t->onTimePercent();
        $accept = $t->avgAcceptSeconds();

        return [
            Stat::make(__('admin_dashboard.today.orders'), number_format($t->ordersToday))
                ->description(__('admin_dashboard.today.orders_hint', ['days' => DashboardFigures::TREND_DAYS]))
                ->descriptionIcon('heroicon-m-shopping-bag')
                ->chart(array_map(floatval(...), $trend['orders']))
                ->color('primary'),
            Stat::make(__('admin_dashboard.today.revenue'), DashboardFigures::money($t->revenue))
                ->description(__('admin_dashboard.today.revenue_hint'))
                ->descriptionIcon('heroicon-m-banknotes')
                ->chart(array_map(fn (int $minor): float => $minor / 100, $trend['revenue']))
                ->color('warning'),
            Stat::make(__('admin_dashboard.today.live'), number_format($t->active))
                ->description(__('admin_dashboard.today.live_hint', ['late' => $t->late, 'waiting' => $t->unaccepted]))
                ->descriptionIcon($t->late > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-fire')
                ->color($t->late > 0 ? 'danger' : 'success'),
            Stat::make(__('admin_dashboard.today.on_time'), $onTime === null ? '—' : number_format($onTime, 0).'%')
                ->description(__('admin_dashboard.today.on_time_hint', ['count' => $t->delivered]))
                ->descriptionIcon('heroicon-m-clock')
                ->color($onTime !== null && $onTime < 85 ? 'danger' : 'success'),
            Stat::make(__('admin_dashboard.today.accept'), $accept === null ? '—' : self::duration($accept))
                ->description(__('admin_dashboard.today.accept_hint', ['count' => $t->accepted]))
                ->descriptionIcon('heroicon-m-bolt')
                ->color($accept !== null && $accept > 120 ? 'warning' : 'success'),
            Stat::make(__('admin_dashboard.today.drivers'), $t->driversOnline === null ? '—' : number_format($t->driversOnline))
                ->description(__('admin_dashboard.today.drivers_hint', ['busy' => $t->driversBusy]))
                ->descriptionIcon('heroicon-m-map-pin')
                ->color('gray'),
        ];
    }

    private static function duration(int $seconds): string
    {
        return $seconds < 60
            ? __('admin_dashboard.sec', ['s' => $seconds])
            : __('admin_dashboard.min_sec', ['m' => intdiv($seconds, 60), 's' => $seconds % 60]);
    }
}
