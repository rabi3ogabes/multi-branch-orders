<?php

namespace App\Filament\Widgets;

use Filament\Widgets\ChartWidget;

/** Orders placed each day over the last two weeks. */
class OrdersTrend extends ChartWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = ['default' => 1, 'xl' => 2];

    public static function canView(): bool
    {
        return DashboardFigures::canView();
    }

    public function getHeading(): string
    {
        return __('admin_dashboard.trend.heading');
    }

    public function getDescription(): string
    {
        return __('admin_dashboard.trend.description', ['days' => DashboardFigures::TREND_DAYS]);
    }

    protected function getType(): string
    {
        return 'line';
    }

    /** @return array<string, mixed> */
    protected function getData(): array
    {
        $trend = DashboardFigures::trend();

        return [
            'datasets' => [[
                'label' => __('admin_dashboard.trend.orders'),
                'data' => $trend['orders'],
                'borderColor' => '#8A1538',
                'backgroundColor' => 'rgba(138, 21, 56, 0.08)',
                'pointBackgroundColor' => '#D4A24E',
                'pointBorderColor' => '#8A1538',
                'pointRadius' => 3,
                'fill' => true,
                'tension' => 0.35,
            ]],
            'labels' => $trend['labels'],
        ];
    }

    /** @return array<string, mixed> */
    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0], 'grid' => ['color' => 'rgba(61, 10, 25, 0.06)']],
                'x' => ['grid' => ['display' => false]],
            ],
        ];
    }
}
