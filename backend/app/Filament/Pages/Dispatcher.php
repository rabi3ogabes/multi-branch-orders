<?php

namespace App\Filament\Pages;

use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\DispatchError;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Enums\WithdrawReason;
use App\Domain\Dispatch\Geo;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Drivers\DriverResource;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/**
 * HQ's live view of dispatch: a map of branches, drivers and deliveries
 * waiting for a driver, plus the trips that need a human (alerts, waiting,
 * with a driver) and the three manual levers: assign, re-dispatch and
 * cancel the pending offer. Everything is limited to the HQ admin's company
 * by tenant scoping.
 */
class Dispatcher extends Page
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Operations;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.dispatcher';

    /** Offline drivers stay on the map this long after their last ping. */
    private const OFFLINE_VISIBLE_MINUTES = 30;

    /** Cards per side-panel section. */
    private const SECTION_LIMIT = 25;

    /** @var array<int, DriverOffer>|null trip id → open offer, filled by panel() for this render */
    private ?array $pendingOffers = null;

    /** Status → marker colour (dot fill). */
    public const STATUS_COLORS = [
        'available' => '#16a34a',
        'on_trip' => '#2563eb',
        'offline' => '#9ca3af',
    ];

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $panel = filament()->getPanel('admin');

        return $user instanceof User && $panel !== null && $user->canAccessPanel($panel)
            && $user->isHqAdmin() && $user->company_id !== null;
    }

    public static function getNavigationLabel(): string
    {
        return __('dispatch_admin.nav.dispatcher');
    }

    public function getTitle(): string|Htmlable
    {
        return __('dispatch_admin.dispatcher.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('dispatch_admin.dispatcher.subtitle');
    }

    /**
     * Called by wire:poll: Livewire re-renders the side panel, and the map
     * (kept out of the morph by wire:ignore) gets its new markers by event.
     */
    public function refresh(): void
    {
        $this->dispatch('dispatcher-map', data: $this->mapData());
    }

    /**
     * Everything the map draws, as plain JSON.
     *
     * @return array{
     *     branches: array<int, array{id: int, name: string, brand: string, color: string, lat: float, lng: float}>,
     *     drivers: array<int, array{id: int, name: string, status: string, status_label: string, color: string, lat: float, lng: float, heading: int|null, battery: int|null, last_seen: string|null}>,
     *     orders: array<int, array{id: int, code: string, branch: string, status: string, lat: float, lng: float, alerted: bool, trip_id: int|null}>,
     * }
     */
    public function mapData(): array
    {
        $ar = app()->getLocale() === 'ar';
        $now = CarbonImmutable::now();

        $branches = Branch::query()->with('brand')->where('is_active', true)->orderBy('id')->get()
            ->map(fn (Branch $b) => [
                'id' => $b->id,
                'name' => $ar ? $b->name_ar : $b->name_en,
                'brand' => $ar ? $b->brand->name_ar : $b->brand->name_en,
                'color' => self::brandColor($b->brand->colors),
                'lat' => (float) $b->lat,
                'lng' => (float) $b->lng,
            ])->values()->all();

        $drivers = Driver::query()->with('user')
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
                'color' => self::STATUS_COLORS[$d->status->value],
                'lat' => (float) $d->last_lat,
                'lng' => (float) $d->last_lng,
                'heading' => $d->last_heading,
                'battery' => $d->last_battery,
                'last_seen' => $d->last_seen_at?->diffForHumans(),
            ])->values()->all();

        $orders = $this->waitingOrders()
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'code' => $o->code,
                'branch' => $ar ? $o->branch->name_ar : $o->branch->name_en,
                'status' => $o->status->label(),
                'lat' => (float) $o->delivery_lat,
                'lng' => (float) $o->delivery_lng,
                'alerted' => $o->trip?->alerted_at !== null,
                'trip_id' => $o->trip_id,
            ])->values()->all();

        return ['branches' => $branches, 'drivers' => $drivers, 'orders' => $orders];
    }

    /**
     * The side panel: alerted and waiting trips (no driver yet) and trips
     * whose driver hasn't picked up (the ones re-dispatch applies to).
     *
     * @return array{alerts: Collection<int, Trip>, waiting: Collection<int, Trip>, on_road: Collection<int, Trip>}
     */
    public function panel(): array
    {
        $base = fn () => Trip::query()->with(['branch.brand', 'driver.user', 'orders']);
        $unassigned = [TripStatus::Pending->value, TripStatus::Offering->value];

        $panel = [
            'alerts' => $base()->whereIn('status', $unassigned)->whereNotNull('alerted_at')
                ->orderBy('alerted_at')->limit(self::SECTION_LIMIT)->get(),
            'waiting' => $base()->whereIn('status', $unassigned)->whereNull('alerted_at')
                ->orderBy('dispatch_at')->limit(self::SECTION_LIMIT)->get(),
            'on_road' => $base()->whereIn('status', [TripStatus::Assigned->value, TripStatus::AtBranch->value])
                ->orderBy('assigned_at')->limit(self::SECTION_LIMIT)->get(),
        ];

        // The open offers of every offering trip on screen, in one query
        // (the page polls every 10 s).
        $offering = $panel['alerts']->concat($panel['waiting'])
            ->filter(fn (Trip $trip) => $trip->status === TripStatus::Offering)
            ->map(fn (Trip $trip) => $trip->id)
            ->values()
            ->all();
        $this->pendingOffers = $offering === [] ? [] : DriverOffer::query()
            ->with('driver.user')
            ->whereIn('trip_id', $offering)
            ->where('status', OfferStatus::Pending)
            ->orderByDesc('id')
            ->get()
            ->unique('trip_id')
            ->keyBy('trip_id')
            ->all();

        return $panel;
    }

    /**
     * @return array{online: int, available: int, on_trip: int, waiting: int, alerts: int}
     */
    public function stats(): array
    {
        $byStatus = Driver::query()->where('active', true)
            ->selectRaw('status, count(*) as total')->groupBy('status')
            ->pluck('total', 'status');
        $unassigned = Trip::query()->whereIn('status', [TripStatus::Pending->value, TripStatus::Offering->value]);

        $available = (int) ($byStatus[DriverStatus::Available->value] ?? 0);
        $onTrip = (int) ($byStatus[DriverStatus::OnTrip->value] ?? 0);

        return [
            'online' => $available + $onTrip,
            'available' => $available,
            'on_trip' => $onTrip,
            'waiting' => (clone $unassigned)->count(),
            'alerts' => (clone $unassigned)->whereNotNull('alerted_at')->count(),
        ];
    }

    public function pendingOffer(Trip $trip): ?DriverOffer
    {
        if ($trip->status !== TripStatus::Offering) {
            return null;
        }
        if ($this->pendingOffers !== null) {
            return $this->pendingOffers[$trip->id] ?? null;
        }

        return $trip->pendingOffer()?->loadMissing('driver.user');
    }

    /**
     * Available drivers of the trip's company, nearest to its branch first.
     * Drivers without a known location come last.
     *
     * @return array<int, string> driver id → label
     */
    public function driverOptions(Trip $trip): array
    {
        $branch = $trip->branch;

        return Driver::query()->with('user')
            ->where('company_id', $trip->company_id)
            ->where('active', true)
            ->where('status', DriverStatus::Available->value)
            ->get()
            ->map(fn (Driver $d) => [
                'driver' => $d,
                'km' => $d->hasLocation() ? Geo::distanceKm((float) $d->last_lat, (float) $d->last_lng, (float) $branch->lat, (float) $branch->lng) : null,
            ])
            ->sortBy(fn (array $row) => $row['km'] ?? PHP_FLOAT_MAX)
            ->mapWithKeys(fn (array $row) => [
                $row['driver']->id => $row['km'] === null
                    ? __('dispatch_admin.dispatcher.actions.assign_option_no_location', ['name' => $row['driver']->user->name])
                    : __('dispatch_admin.dispatcher.actions.assign_option', ['name' => $row['driver']->user->name, 'km' => number_format($row['km'], 1)]),
            ])
            ->all();
    }

    public function assignAction(): Action
    {
        return Action::make('assign')
            ->label(__('dispatch_admin.dispatcher.actions.assign'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->size('sm')
            ->modalHeading(fn (array $arguments) => __('dispatch_admin.dispatcher.actions.assign_heading', ['id' => $arguments['trip'] ?? '']))
            ->modalDescription(__('dispatch_admin.dispatcher.actions.assign_description'))
            ->modalSubmitActionLabel(__('dispatch_admin.dispatcher.actions.assign'))
            ->schema(fn (array $arguments) => [
                Select::make('driver_id')
                    ->label(__('dispatch_admin.dispatcher.actions.assign_driver'))
                    ->helperText(__('dispatch_admin.dispatcher.actions.assign_driver_help'))
                    ->options(fn () => $this->driverOptions($this->trip($arguments)))
                    ->noOptionsMessage(__('dispatch_admin.dispatcher.actions.assign_none'))
                    ->placeholder(__('dispatch_admin.dispatcher.actions.assign_none'))
                    ->searchable()
                    ->required(),
            ])
            ->action(function (array $data, array $arguments): void {
                $trip = $this->trip($arguments);
                $driver = Driver::query()->with('user')->whereKey((int) $data['driver_id'])->firstOrFail();
                /** @var User $by */
                $by = auth()->user();

                $this->attempt(function () use ($trip, $driver, $by) {
                    app(TripFlow::class)->assign($trip, $driver, $by);

                    return __('dispatch_admin.dispatcher.actions.assigned', ['id' => $trip->id, 'name' => $driver->user->name]);
                });
            });
    }

    public function redispatchAction(): Action
    {
        return Action::make('redispatch')
            ->label(__('dispatch_admin.dispatcher.actions.redispatch'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('warning')
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => __('dispatch_admin.dispatcher.actions.redispatch_heading', ['id' => $arguments['trip'] ?? '']))
            ->modalDescription(__('dispatch_admin.dispatcher.actions.redispatch_description'))
            ->action(function (array $arguments): void {
                $trip = $this->trip($arguments);

                $this->attempt(function () use ($trip) {
                    app(TripFlow::class)->withdraw($trip, WithdrawReason::Manual);

                    return __('dispatch_admin.dispatcher.actions.redispatched', ['id' => $trip->id]);
                });
            });
    }

    public function cancelOfferAction(): Action
    {
        return Action::make('cancelOffer')
            ->label(__('dispatch_admin.dispatcher.actions.cancel_offer'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => __('dispatch_admin.dispatcher.actions.cancel_offer_heading', ['id' => $arguments['trip'] ?? '']))
            ->modalDescription(__('dispatch_admin.dispatcher.actions.cancel_offer_description'))
            ->action(function (array $arguments): void {
                $trip = $this->trip($arguments);

                $this->attempt(function () use ($trip) {
                    app(TripFlow::class)->cancelOffer($trip);

                    return __('dispatch_admin.dispatcher.actions.offer_cancelled', ['id' => $trip->id]);
                });
            });
    }

    /**
     * Delivery orders in the HQ's branches still without a driver.
     *
     * @return Collection<int, Order>
     */
    private function waitingOrders(): Collection
    {
        $statuses = array_map(fn (OrderStatus $s) => $s->value, array_filter(
            OrderStatus::active(),
            fn (OrderStatus $s) => ! in_array($s, [OrderStatus::PickedUp, OrderStatus::OnTheWay, OrderStatus::Arrived], true),
        ));

        return Order::query()->with(['branch', 'trip'])
            ->where('type', OrderType::Delivery->value)
            ->whereNull('driver_id')
            ->whereIn('status', array_values($statuses))
            ->whereNotNull('delivery_lat')->whereNotNull('delivery_lng')
            ->orderBy('id')
            ->get();
    }

    /**
     * The trip named in the action's arguments. Tenant scoping turns another
     * company's trip into a 404.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function trip(array $arguments): Trip
    {
        return Trip::query()->with('branch')->findOrFail((int) ($arguments['trip'] ?? 0));
    }

    /**
     * Runs a dispatch change, reports it, and refreshes the map.
     *
     * @param  callable(): string  $change  returns the success message
     */
    private function attempt(callable $change): void
    {
        try {
            $message = $change();
            Notification::make()->title($message)->success()->send();
        } catch (DispatchError $e) {
            Notification::make()->title(__('dispatch_admin.dispatcher.actions.failed'))->body($e->getMessage())->danger()->send();
        }

        $this->refresh();
    }

    /**
     * @param  array{primary?: string, secondary?: string}|null  $colors
     */
    private static function brandColor(?array $colors): string
    {
        $primary = $colors['primary'] ?? null;

        return is_string($primary) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $primary) === 1 ? $primary : '#8A1538';
    }
}
