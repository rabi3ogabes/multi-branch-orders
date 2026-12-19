<?php

namespace App\Filament\Widgets;

use App\Domain\Analytics\ControlTower\ControlTowerAccess;
use App\Domain\Analytics\ControlTower\ControlTowerScope;
use App\Domain\Analytics\ControlTower\ControlTowerSnapshot;
use App\Domain\Analytics\ControlTower\Snapshot;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Filament\Support\Money;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The dashboard's figures, built once per request for the signed-in
 * manager's company, brands or branches (the control tower's scope).
 */
final class DashboardFigures
{
    public const TREND_DAYS = 14;

    public static function canView(): bool
    {
        return app(ControlTowerAccess::class)->canView(self::user());
    }

    public static function scope(): ?ControlTowerScope
    {
        $user = self::user();

        return $user === null ? null : once(fn (): ControlTowerScope => app(ControlTowerAccess::class)->scope($user));
    }

    public static function snapshot(): ?Snapshot
    {
        $scope = self::scope();

        return $scope === null ? null : once(fn (): Snapshot => app(ControlTowerSnapshot::class)->build($scope, CarbonImmutable::now()));
    }

    public static function money(int $minor): string
    {
        return Money::formatIn($minor, self::snapshot()?->currency);
    }

    /** The timezone the days are counted in: the first branch's, else the app's. */
    public static function timezone(): string
    {
        foreach (self::snapshot()->branches ?? [] as $row) {
            if (filled($row->timezone)) {
                return (string) $row->timezone;
            }
        }

        return (string) config('app.timezone', 'UTC');
    }

    /**
     * Orders placed and revenue (not counting rejected or cancelled orders)
     * for each of the last days, oldest first.
     *
     * @return array{labels: list<string>, orders: list<int>, revenue: list<int>}
     */
    public static function trend(): array
    {
        return once(function (): array {
            $tz = self::timezone();
            $today = CarbonImmutable::now($tz)->startOfDay();
            $from = $today->subDays(self::TREND_DAYS - 1);
            $days = [];
            for ($d = $from; $d->lte($today); $d = $d->addDay()) {
                $days[$d->format('Y-m-d')] = ['orders' => 0, 'revenue' => 0];
            }

            $branchIds = self::scope()->branchIds ?? [];
            if ($branchIds !== []) {
                $lost = [OrderStatus::Rejected, OrderStatus::CancelledByCustomer, OrderStatus::CancelledByBranch, OrderStatus::Refunded];
                Order::withoutGlobalScopes()
                    ->select(['id', 'status', 'total', 'created_at'])
                    ->whereIn('branch_id', $branchIds)
                    ->where('created_at', '>=', $from->utc())
                    ->orderBy('id')
                    ->chunk(2000, function ($orders) use (&$days, $tz, $lost): void {
                        /** @var Order $order */
                        foreach ($orders as $order) {
                            $key = $order->created_at->setTimezone($tz)->format('Y-m-d');
                            if (! isset($days[$key])) {
                                continue;
                            }
                            $days[$key]['orders']++;
                            if (! in_array($order->status, $lost, true)) {
                                $days[$key]['revenue'] += (int) $order->total;
                            }
                        }
                    });
            }

            $locale = app()->getLocale();

            return [
                'labels' => array_map(fn (string $day): string => CarbonImmutable::parse($day)->settings(['locale' => $locale])->translatedFormat('j M'), array_keys($days)),
                'orders' => array_values(array_map(fn (array $d): int => $d['orders'], $days)),
                'revenue' => array_values(array_map(fn (array $d): int => $d['revenue'], $days)),
            ];
        });
    }

    private static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
