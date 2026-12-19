<?php

namespace App\Filament\Pages;

use App\Domain\Analytics\ControlTower\AlertFeed;
use App\Domain\Analytics\ControlTower\ControlTowerAccess;
use App\Domain\Analytics\ControlTower\ControlTowerScope;
use App\Domain\Analytics\ControlTower\ControlTowerSnapshot;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Analytics\ControlTower\Models\ControlTowerAlert;
use App\Domain\Analytics\ControlTower\Snapshot;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Seo\Money;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Drivers\DriverResource;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/**
 * The HQ control tower: live KPI tiles, a map of branches (coloured by
 * status) and drivers, a brand / branch table and the alerts feed with
 * acknowledge. HQ admins see their company, brand managers their brands,
 * branch managers their branches (ControlTowerAccess). Livewire polls every
 * 10 seconds; the map island gets fresh markers by browser event.
 */
class ControlTower extends Page
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Operations;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'control-tower';

    protected string $view = 'filament.pages.control-tower';

    /** Offline drivers stay on the map this long after their last ping. */
    private const OFFLINE_VISIBLE_MINUTES = 30;

    /** Feed items shown. */
    private const FEED_LIMIT = 40;

    public const BRANCH_COLORS = [
        'open' => '#16a34a',
        'busy' => '#d97706',
        'paused' => '#dc2626',
        'closed' => '#6b7280',
    ];

    public const DRIVER_COLORS = [
        'available' => '#16a34a',
        'on_trip' => '#2563eb',
        'offline' => '#9ca3af',
    ];

    /** Table grouping: brands | branches. */
    public string $level = 'branches';

    /** Feed shows acknowledged alerts too. */
    public bool $showAcknowledged = false;

    private ?Snapshot $snapshotCache = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $panel = filament()->getPanel('admin');

        return $user instanceof User && $panel !== null && $user->canAccessPanel($panel)
            && app(ControlTowerAccess::class)->canView($user);
    }

    public static function getNavigationLabel(): string
    {
        return __('control_tower.nav');
    }

    public function getTitle(): string|Htmlable
    {
        return __('control_tower.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('control_tower.subheading');
    }

    /** wire:poll: the panel re-renders, the map gets its markers by event. */
    public function refresh(): void
    {
        $this->dispatch('control-tower-map', data: $this->mapData());
    }

    public function setLevel(string $level): void
    {
        $this->level = $level === 'brands' ? 'brands' : 'branches';
    }

    public function toggleAcknowledged(): void
    {
        $this->showAcknowledged = ! $this->showAcknowledged;
    }

    public function snapshot(): Snapshot
    {
        return $this->snapshotCache ??= app(ControlTowerSnapshot::class)->build($this->scope(), CarbonImmutable::now());
    }

    public function money(int $minor): string
    {
        $currency = $this->snapshot()->currency;

        return $currency === '' ? number_format($minor / 100, 2) : Money::display($minor, $currency, app()->getLocale());
    }

    public function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        return $seconds < 60
            ? __('control_tower.units.seconds', ['n' => $seconds])
            : __('control_tower.units.minutes_seconds', ['m' => intdiv($seconds, 60), 's' => str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT)]);
    }

    /**
     * @return array{
     *     branches: list<array{id: int, name: string, brand: string, status: string, status_label: string, color: string, lat: float, lng: float, active: int, late: int}>,
     *     drivers: list<array{id: int, name: string, status: string, status_label: string, color: string, lat: float, lng: float, last_seen: string|null}>,
     * }
     */
    public function mapData(): array
    {
        $now = CarbonImmutable::now();
        $scope = $this->scope();
        $snapshot = $this->snapshot();

        $branches = array_values(Branch::withoutGlobalScopes()->with('brand')
            ->whereIn('id', $scope->branchIds)
            ->orderBy('id')->get()
            ->map(function (Branch $b) use ($now, $snapshot) {
                $status = $b->effectiveStatus($now);
                $row = $snapshot->branch($b->id);

                return [
                    'id' => $b->id,
                    'name' => $b->localized('name'),
                    'brand' => $b->brand->localized('name'),
                    'status' => $status->value,
                    'status_label' => self::branchStatusLabel($status),
                    'color' => self::BRANCH_COLORS[$status->value],
                    'lat' => (float) $b->lat,
                    'lng' => (float) $b->lng,
                    'active' => $row?->figures->active ?? 0,
                    'late' => $row?->figures->late ?? 0,
                ];
            })->all());

        $drivers = array_values(Driver::withoutGlobalScopes()->with('user')
            ->where('company_id', $scope->companyId)
            ->where('active', true)
            ->whereNotNull('last_lat')->whereNotNull('last_lng')
            ->where(fn ($q) => $q->where('status', '!=', DriverStatus::Offline->value)
                ->orWhere('last_seen_at', '>=', $now->subMinutes(self::OFFLINE_VISIBLE_MINUTES)))
            ->orderBy('id')->get()
            ->map(fn (Driver $d) => [
                'id' => $d->id,
                'name' => $d->user->name,
                'status' => $d->status->value,
                'status_label' => DriverResource::statusLabel($d->status),
                'color' => self::DRIVER_COLORS[$d->status->value],
                'lat' => (float) $d->last_lat,
                'lng' => (float) $d->last_lng,
                'last_seen' => $d->last_seen_at?->diffForHumans(),
            ])->all());

        return ['branches' => $branches, 'drivers' => $drivers];
    }

    /**
     * The newest alerts the viewer may see.
     *
     * @return Collection<int, ControlTowerAlert>
     */
    public function feed(): Collection
    {
        return $this->alerts()
            ->with(['branch', 'driver.user', 'order', 'acknowledger'])
            ->when(! $this->showAcknowledged, fn ($q) => $q->whereNull('acknowledged_at'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::FEED_LIMIT)
            ->get();
    }

    /**
     * Open (unacknowledged) alerts per severity.
     *
     * @return array<string, int>
     */
    public function openCounts(): array
    {
        $counts = $this->alerts()->whereNull('acknowledged_at')
            ->selectRaw('severity, count(*) as total')->groupBy('severity')
            ->pluck('total', 'severity');

        $out = [];
        foreach (AlertSeverity::cases() as $severity) {
            $out[$severity->value] = (int) ($counts[$severity->value] ?? 0);
        }

        return $out;
    }

    public function acknowledgeAction(): Action
    {
        return Action::make('acknowledge')
            ->label(__('control_tower.feed.acknowledge'))
            ->icon(Heroicon::OutlinedCheck)
            ->color('gray')
            ->size('sm')
            ->action(function (array $arguments): void {
                /** @var User $user */
                $user = auth()->user();
                $alert = $this->alerts()->findOrFail((int) ($arguments['alert'] ?? 0));

                app(AlertFeed::class)->acknowledge($alert, $user)
                    ? Notification::make()->title(__('control_tower.feed.acknowledged_toast'))->success()->send()
                    : Notification::make()->title(__('control_tower.feed.already_acknowledged'))->warning()->send();
            });
    }

    public static function branchStatusLabel(BranchStatus $status): string
    {
        return __('control_tower.branch_status.'.$status->value);
    }

    private function scope(): ControlTowerScope
    {
        /** @var User $user */
        $user = auth()->user();

        return app(ControlTowerAccess::class)->scope($user);
    }

    /**
     * @return Builder<ControlTowerAlert>
     */
    private function alerts(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return app(ControlTowerAccess::class)->alerts($user);
    }
}
