<?php

namespace App\Filament\Pages;

use App\Domain\Analytics\ControlTower\ControlTowerAccess;
use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\DriveThru\CheckIns;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Domain\Shared\Settings\SettingsService;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Throwable;
use UnitEnum;

/**
 * The drive-thru window: a screen for the person at the window. Cars at the
 * window come first (longest wait on top), then cars close by (nearest
 * first), then cars on their way, then orders whose customer has not set
 * off. Each card shows the car as staff see it from the window: plate,
 * colour, make, lane. "Bag ready" and "Hand to car" move the order on. The
 * page polls every few seconds and chimes when a new car pulls in.
 */
class DriveThruWindow extends Page
{
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Operations;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'drive-thru-window';

    protected string $view = 'filament.pages.drive-thru-window';

    public const SECTIONS = ['window', 'close', 'coming', 'ordered'];

    /** The branch on screen. */
    public ?int $branchId = null;

    /**
     * Orders already at the window on the last refresh: new ones chime.
     *
     * @var list<int>
     */
    public array $atWindow = [];

    public static function canAccess(): bool
    {
        $user = self::user();
        $panel = filament()->getPanel('admin');

        return $user !== null && $panel !== null && $user->canAccessPanel($panel)
            && app(ControlTowerAccess::class)->canView($user);
    }

    public static function getNavigationLabel(): string
    {
        return __('drive_thru.window.nav');
    }

    public function getTitle(): string|Htmlable
    {
        return __('drive_thru.window.title');
    }

    public function getSubheading(): string
    {
        return __('drive_thru.window.subheading');
    }

    public function mount(): void
    {
        $this->branchId = array_key_first($this->branches());
        $this->atWindow = $this->windowIds();
    }

    private static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * Drive-thru branches this user works with, id => name.
     *
     * @return array<int, string>
     */
    public function branches(): array
    {
        $user = self::user();
        if ($user === null) {
            return [];
        }
        $ids = app(ControlTowerAccess::class)->scope($user)->branchIds;

        return Branch::withoutGlobalScopes()
            ->whereIn('id', $ids)
            ->where('drive_thru', true)
            ->orderBy('name_en')
            ->get()
            ->mapWithKeys(fn (Branch $branch): array => [$branch->id => $branch->localized('name')])
            ->all();
    }

    public function updatedBranchId(): void
    {
        if (! array_key_exists((int) $this->branchId, $this->branches())) {
            $this->branchId = array_key_first($this->branches());
        }
        $this->atWindow = $this->windowIds();
    }

    /** The poll: chime for cars that pulled in since the last one. */
    public function refreshWindow(): void
    {
        $now = $this->windowIds();
        if (array_diff($now, $this->atWindow) !== []) {
            $this->dispatch('drive-thru-chime');
        }
        $this->atWindow = $now;
    }

    public function branch(): ?Branch
    {
        if ($this->branchId === null || ! array_key_exists($this->branchId, $this->branches())) {
            return null;
        }

        return Branch::withoutGlobalScopes()->find($this->branchId);
    }

    /**
     * Open drive-thru orders in their sections, each as the card shows it.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function sections(): array
    {
        $sections = array_fill_keys(self::SECTIONS, []);
        $branch = $this->branch();
        if ($branch === null) {
            return $sections;
        }

        $lanes = $branch->laneNames();
        $now = CarbonImmutable::now();
        $orders = $this->openOrders($branch)->load('items');
        $waitLimit = $this->waitLimit($branch);

        foreach ($orders as $order) {
            $distance = $order->customer_located_at?->greaterThan($now->subSeconds(CheckIns::FRESH_SECONDS))
                ? $order->customer_distance_m : null;
            $section = match (true) {
                $order->customer_arrived_at !== null => 'window',
                $distance !== null && $distance <= $branch->drive_thru_approach_m => 'close',
                $order->customer_on_way_at !== null || $distance !== null => 'coming',
                default => 'ordered',
            };
            $sections[$section][] = $this->card($order, $lanes, $distance, $now, $waitLimit);
        }

        usort($sections['window'], fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
        usort($sections['close'], fn (array $a, array $b): int => $a['distance_m'] <=> $b['distance_m']);
        usort($sections['coming'], fn (array $a, array $b): int => ($a['distance_m'] ?? PHP_INT_MAX) <=> ($b['distance_m'] ?? PHP_INT_MAX));

        return $sections;
    }

    /**
     * Today at this window (the branch's own day): cars served, and how long
     * a car that checked in waited for its order, on average.
     *
     * @return array{served: int, average_wait: string|null, slow: bool}
     */
    public function today(): array
    {
        $branch = $this->branch();
        if ($branch === null) {
            return ['served' => 0, 'average_wait' => null, 'slow' => false];
        }
        $start = CarbonImmutable::now($branch->timezone)->startOfDay()->utc();

        $served = Order::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->where('type', OrderType::DriveThru->value)
            ->where('status', OrderStatus::Delivered->value)
            ->where('delivered_at', '>=', $start)
            ->get(['id', 'customer_arrived_at', 'delivered_at']);

        $waits = $served
            ->filter(fn (Order $o): bool => $o->customer_arrived_at !== null && $o->delivered_at !== null)
            ->map(fn (Order $o): int => (int) max(0, $o->delivered_at?->getTimestamp() - $o->customer_arrived_at?->getTimestamp()));
        $average = $waits->isEmpty() ? null : (int) round($waits->avg() ?? 0);

        return [
            'served' => $served->count(),
            'average_wait' => $average === null ? null : self::duration($average),
            'slow' => $average !== null && $average >= $this->waitLimit($branch) * 60,
        ];
    }

    /** "45 s", "3 min 20 s". */
    public static function duration(int $seconds): string
    {
        if ($seconds < 60) {
            return __('drive_thru.window.sec', ['value' => $seconds]);
        }
        $rest = $seconds % 60;

        return $rest === 0
            ? __('drive_thru.window.min', ['value' => intdiv($seconds, 60)])
            : __('drive_thru.window.min_sec', ['min' => intdiv($seconds, 60), 'sec' => $rest]);
    }

    /**
     * The branch's lanes, as the stage draws them.
     *
     * @return list<string>
     */
    public function lanes(): array
    {
        return $this->branch()?->laneNames() ?? [];
    }

    /** Minutes a car may wait at the window, for the target on screen. */
    public function waitTarget(): ?int
    {
        $branch = $this->branch();

        return $branch === null ? null : $this->waitLimit($branch);
    }

    /** The branch's clock, for pickup times. */
    public function timezone(): string
    {
        return $this->branch()->timezone ?? (string) config('app.timezone');
    }

    /** Minutes a car may wait at the window before the managers hear. */
    private function waitLimit(Branch $branch): int
    {
        return max(1, (int) app(SettingsService::class)->get('notifications.drive_thru_wait_minutes', $branch->settingScope(), 5));
    }

    public function markReady(int $orderId): void
    {
        $this->move($orderId, OrderStatus::Ready, 'ready_done');
    }

    public function handOver(int $orderId): void
    {
        $this->move($orderId, OrderStatus::Delivered, 'handed_done');
    }

    private function move(int $orderId, OrderStatus $to, string $doneKey): void
    {
        $branch = $this->branch();
        $user = self::user();
        $order = $branch === null ? null : $this->openOrders($branch)->firstWhere('id', $orderId);
        if ($order === null || $user === null || ! Gate::forUser($user)->allows('operate', $order)) {
            Notification::make()->title(__('drive_thru.window.gone'))->warning()->send();

            return;
        }

        try {
            app(OrderStateMachine::class)->transition($order, $to, Actor::staff($user));
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title(__('drive_thru.window.failed'))->danger()->send();

            return;
        }

        $plate = (string) ($order->vehicle['plate'] ?? $order->code);
        Notification::make()->title(__('drive_thru.window.'.$doneKey, ['plate' => $plate, 'code' => $order->code]))->success()->send();
        $this->atWindow = $this->windowIds();
    }

    /** @return Collection<int, Order> */
    private function openOrders(Branch $branch): Collection
    {
        return Order::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->where('type', OrderType::DriveThru->value)
            ->whereIn('status', array_map(fn (OrderStatus $s): string => $s->value, OrderStatus::active()))
            ->orderBy('created_at')
            ->get();
    }

    /** @return list<int> */
    private function windowIds(): array
    {
        $branch = $this->branch();
        if ($branch === null) {
            return [];
        }

        $ids = [];
        foreach ($this->openOrders($branch) as $order) {
            if ($order->customer_arrived_at !== null) {
                $ids[] = $order->id;
            }
        }

        return $ids;
    }

    /**
     * @param  list<string>  $lanes
     * @return array<string, mixed>
     */
    private function card(Order $order, array $lanes, ?int $distance, CarbonImmutable $now, int $waitLimit): array
    {
        $vehicle = is_array($order->vehicle) ? $order->vehicle : [];
        $color = trim((string) ($vehicle['color'] ?? ''));
        $colorKey = 'drive_thru.colors.'.strtolower($color);
        $arabic = app()->getLocale() === 'ar';

        return [
            'id' => $order->id,
            'code' => $order->code,
            'status' => $order->status->value,
            'held' => $order->isOnHold(),
            'status_label' => $order->isWaitingForPickupTime()
                ? __('drive_thru.window.status.scheduled', [
                    'time' => $order->pickup_at?->setTimezone($this->timezone())->format('H:i'),
                    'start' => $order->kitchen_start_at?->setTimezone($this->timezone())->format('H:i') ?? '—',
                ])
                : __('drive_thru.window.status.'.($order->isHeldForCustomer() ? 'held' : match ($order->status) {
                    OrderStatus::Placed, OrderStatus::PendingAcceptance => 'new',
                    OrderStatus::Accepted => 'accepted',
                    OrderStatus::Preparing => 'preparing',
                    OrderStatus::Ready => 'ready',
                    default => 'other',
                })),
            'can_ready' => $order->status === OrderStatus::Preparing,
            'can_hand' => $order->status === OrderStatus::Ready,
            'plate' => (string) ($vehicle['plate'] ?? ''),
            'color' => $color === '' ? '' : (__($colorKey) !== $colorKey ? __($colorKey) : $color),
            'swatch' => self::SWATCHES[strtolower($color)] ?? null,
            'make' => (string) ($vehicle['make'] ?? ''),
            'lane' => $order->lane !== null ? ($lanes[$order->lane - 1] ?? __('orders.drive_thru.lane', ['number' => $order->lane])) : null,
            'lane_number' => $order->lane,
            'distance_m' => $distance,
            'distance' => $distance === null ? null : self::distance($distance),
            'waiting' => $order->customer_arrived_at !== null ? self::minutes($order->customer_arrived_at, $now) : null,
            // How far into the branch's wait limit the car is, 0–1, for the bar.
            'wait_share' => $order->customer_arrived_at !== null
                ? min(1.0, $order->customer_arrived_at->diffInSeconds($now, true) / ($waitLimit * 60))
                : null,
            // Waited past the branch's limit: the managers have been told.
            'late' => $order->customer_arrived_at !== null
                && $order->customer_arrived_at->diffInMinutes($now, true) >= $waitLimit,
            'placed' => self::minutes($order->created_at, $now),
            'items' => $order->items->map(fn (OrderItem $item): string => $item->quantity.'× '.($arabic && $item->name_ar !== '' ? $item->name_ar : $item->name_en))->all(),
            'sort' => $order->customer_arrived_at?->getTimestamp() ?? 0,
        ];
    }

    /** "850 m", "2.4 km", "12 km". */
    public static function distance(int $metres): string
    {
        if ($metres < 1000) {
            return __('drive_thru.window.m', ['value' => (int) (round($metres / 10) * 10)]);
        }
        $km = $metres / 1000;

        return __('drive_thru.window.km', ['value' => $km < 10 ? number_format($km, 1) : (string) (int) round($km)]);
    }

    /** "3 min", "under a minute". */
    private static function minutes(CarbonInterface $since, CarbonImmutable $now): string
    {
        $minutes = (int) floor($since->diffInSeconds($now, true) / 60);

        return $minutes < 1 ? __('drive_thru.window.just_now') : __('drive_thru.window.min', ['value' => $minutes]);
    }

    /** The swatches the customer app offers, so the screen shows the same colour. */
    private const SWATCHES = [
        'white' => '#F5F5F4', 'black' => '#1C1917', 'silver' => '#C7CBD1', 'grey' => '#7C8087', 'gray' => '#7C8087',
        'red' => '#B42318', 'blue' => '#1D4ED8', 'green' => '#166534', 'beige' => '#D9C7A3', 'brown' => '#6B4226',
        'gold' => '#C9A24E',
    ];
}
