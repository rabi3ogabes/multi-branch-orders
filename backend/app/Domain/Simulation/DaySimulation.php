<?php

namespace App\Domain\Simulation;

use App\Domain\Analytics\Anomalies\AnomalyDetector;
use App\Domain\Analytics\ControlTower\Models\ControlTowerAlert;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Events\BranchStatusChanged;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Company;
use App\Domain\Customers\Models\Customer;
use App\Domain\Dispatch\Dispatcher;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Enums\WithdrawReason;
use App\Domain\Dispatch\Events\TripWithdrawn;
use App\Domain\Dispatch\Geo;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\ShiftService;
use App\Domain\Dispatch\Simulation\Simulator;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Identity\DeviceRegistry;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Marketing\Campaigns\CampaignDefaults;
use App\Domain\Marketing\Triggers\RatingFollowUp;
use App\Domain\Marketing\Triggers\RatingRequestTrigger;
use App\Domain\Marketing\Triggers\WelcomeTrigger;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Domain\Notifications\Managers\ManagerAlertRaised;
use App\Domain\Notifications\Managers\ManagerAlerts;
use App\Domain\Notifications\Managers\SlaMonitor;
use App\Domain\Orders\AcceptanceMonitor;
use App\Domain\Orders\Checkout;
use App\Domain\Orders\Enums\ActorType;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Events\OrderAcceptanceEscalated;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Ratings;
use App\Domain\Orders\Routing\RouteUnavailable;
use App\Domain\Orders\Support\Actor;
use App\Domain\Orders\TransitionDenied;
use App\Domain\Shared\Settings\SettingsService;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * A whole trading day for one company on a simulated clock, driven through
 * the real domain services: checkout (routing, auto-accept), the order
 * state machine, the acceptance monitor, the dispatcher with simulated
 * drivers (offers, pickup, OTP delivery), the SLA monitor, ratings and
 * their follow-up, the marketing triggers and the anomaly detector. Each
 * runs on the cadence the scheduler gives it in production.
 *
 * Scenarios on top of a normal day across every brand and branch:
 * - a branch that rejects some orders, and one whose tablet nobody watches
 *   (escalation → manager → reroute or apology);
 * - an overload burst on an auto-accept branch with a short-staffed kitchen
 *   (busy mode, longer ETAs);
 * - a driver whose phone dies on the way to the branch (reassignment);
 * - kitchens running late on some orders (SLA alerts, late deliveries);
 * - customer cancellations, pickups, ratings (one disappointed customer).
 *
 * Random choices come from mt_rand, seeded by the caller.
 */
final class DaySimulation
{
    /** Simulated seconds per loop while orders are moving. */
    public const STEP_SECONDS = 10;

    /** Loop step when nothing is moving (drivers still report in time). */
    private const IDLE_STEP_SECONDS = 60;

    /** After the last arrival, how long orders get to finish. */
    private const TAIL_MINUTES = 150;

    /** Ratings happen this long after delivery. */
    private const RATE_AFTER_MINUTES = 10;

    /** Kept running after the last order so rating requests and welcomes come due. */
    private const WIND_DOWN_MINUTES = 70;

    private const KITCHEN_PHONE = '+966509970001';

    private const CUSTOMER_PHONE_PREFIX = '+96650998';

    /** @var Closure(string): void */
    private Closure $log;

    private CarbonImmutable $start;

    private CarbonImmutable $now;

    private User $kitchen;

    /** @var Collection<int, Branch> */
    private Collection $branches;

    /** @var array{burst: Branch, unattended: Branch, rejecting: Branch, cancelling: Branch} */
    private array $roles;

    /** @var array<int, list<array{product_id: int, option_ids: list<int>}>> brand id → orderable lines */
    private array $menus = [];

    /** @var list<User> */
    private array $customers = [];

    /** @var list<array{at: CarbonImmutable, kind: string, branch: Branch, late: bool, customer: int, lat: float, lng: float}> */
    private array $plan = [];

    /** @var array<int, array{kind: string, late: bool, late_minutes: int, user: User, tap_seconds: int, busy_at_placement: bool, rated: bool}> order id → simulation notes */
    private array $orders = [];

    private int $refused = 0;

    /** @var array{escalated: list<int>, busy: list<string>, withdrawn: list<array{trip: int, reason: string}>, manager_alerts: array<string, int>} */
    private array $seen = ['escalated' => [], 'busy' => [], 'withdrawn' => [], 'manager_alerts' => []];

    private bool $recording = false;

    /** @var array{driver: Driver, trip: int, at: CarbonImmutable}|null */
    private ?array $deadDriver = null;

    /** The burst branch's real capacity while it is short-staffed. */
    private ?int $burstCapacity = null;

    private bool $burstDone = false;

    private int $anomalyRuns = 0;

    private int $anomalyAlerts = 0;

    private ?string $anomalyError = null;

    private int $ratingsGiven = 0;

    public function __construct(
        private readonly Checkout $checkout,
        private readonly OrderStateMachine $machine,
        private readonly Dispatcher $dispatcher,
        private readonly AcceptanceMonitor $acceptance,
        private readonly SlaMonitor $sla,
        private readonly AnomalyDetector $anomalies,
        private readonly Simulator $simulator,
        private readonly ShiftService $shifts,
        private readonly Ratings $ratings,
        private readonly RatingFollowUp $followUp,
        private readonly CampaignDefaults $campaigns,
        private readonly RatingRequestTrigger $ratingRequests,
        private readonly WelcomeTrigger $welcomes,
        private readonly DeviceRegistry $devices,
        private readonly SettingsService $settings,
        private readonly TenantContext $tenancy,
    ) {
        $this->log = static function (string $line): void {};
    }

    /**
     * @param  Closure(string): void  $log
     */
    public function onEvent(Closure $log): self
    {
        $this->log = $log;

        return $this;
    }

    /**
     * Run the day. The clock is restored afterwards; the caller decides
     * whether the data stays (see RollbackSandbox).
     */
    public function run(Company $company, int $orderCount, ?CarbonImmutable $from = null): DayReport
    {
        $orderCount = max(10, $orderCount);
        $this->branches = Branch::withoutGlobalScopes()->with('brand')
            ->where('company_id', $company->id)->where('is_active', true)
            ->orderBy('id')->get();
        if ($this->branches->count() < 2) {
            throw new \RuntimeException('The company needs at least two active branches for a day simulation.');
        }

        $windowMinutes = (int) min(720, max(40, ceil($orderCount * 1.5)));
        $this->start = $this->openingMoment($from ?? $this->lunchTomorrow(), $windowMinutes);
        $this->now = $this->start;
        Date::setTestNow($this->now);
        $this->listen();

        try {
            $this->say(sprintf('Day simulation for %s from %s UTC: %d orders over %d minutes.', $company->name, $this->start->format('D Y-m-d H:i'), $orderCount, $windowMinutes));
            $this->prepare($company, $orderCount);
            $this->planDay($orderCount, $windowMinutes);
            $drivers = $this->simulator->ensureDrivers($company, $this->driverCount($orderCount, $windowMinutes));
            $this->simulator->bringOnline($drivers, $this->branches, $this->now);
            $this->say(sprintf('%d simulated drivers online; roles: burst %s, rejecting %s, unattended %s.', $drivers->count(), $this->name($this->roles['burst']), $this->name($this->roles['rejecting']), $this->name($this->roles['unattended'])));

            $this->recording = true;
            $this->loop($drivers, $windowMinutes);
            $this->recording = false;

            $this->simulator->stop($drivers, $this->now);
            // The silent driver was sent offline by the dispatcher when it
            // took the trip back; make sure of it if that never happened.
            if ($this->deadDriver !== null && $this->deadDriver['driver']->refresh()->status !== DriverStatus::Offline && $this->deadDriver['driver']->activeTrip() === null) {
                $this->shifts->forceOffline($this->deadDriver['driver'], $this->now);
            }

            return $this->report($company, $drivers->count());
        } finally {
            $this->recording = false;
            $this->restoreBurstCapacity();
            Date::setTestNow();
        }
    }

    // ── Set-up ──────────────────────────────────────────────────────────

    /** Tomorrow's lunch service (12:30) in the first branch's timezone, in UTC. */
    private function lunchTomorrow(): CarbonImmutable
    {
        $timezone = (string) ($this->branches->first()?->timezone ?: 'UTC');

        return CarbonImmutable::now($timezone)->addDay()->setTime(12, 30)->utc();
    }

    /**
     * The first moment, from $from, when every branch takes orders and
     * still will at the end of the order window; else when most do.
     */
    private function openingMoment(CarbonImmutable $from, int $windowMinutes): CarbonImmutable
    {
        $best = $from;
        $bestOpen = -1;
        for ($i = 0, $moment = $from; $i < 7 * 24 * 4; $i++, $moment = $moment->addMinutes(15)) {
            $open = $this->branches->filter(fn (Branch $b) => $b->acceptsOrdersAt($moment) && $b->acceptsOrdersAt($moment->addMinutes($windowMinutes)))->count();
            if ($open === $this->branches->count()) {
                return $moment;
            }
            if ($open > $bestOpen) {
                [$best, $bestOpen] = [$moment, $open];
            }
        }

        return $best;
    }

    private function prepare(Company $company, int $orderCount): void
    {
        // The automatic campaigns (idempotent), so rating requests and
        // welcomes have something to send.
        $this->campaigns->install($company);

        $this->kitchen = User::query()->firstOrCreate(
            ['phone' => self::KITCHEN_PHONE],
            ['name' => 'Sim Kitchen Tablet', 'type' => UserType::Staff, 'locale' => 'en', 'is_active' => true, 'company_id' => $company->id, 'phone_verified_at' => $this->now],
        );
        if (! $this->kitchen->hasRole(Role::BranchStaff->value)) {
            $this->kitchen->assignRole(Role::BranchStaff->value);
        }

        $count = max(5, intdiv($orderCount, 3));
        for ($n = 1; $n <= $count; $n++) {
            $user = User::query()->firstOrCreate(
                ['phone' => self::CUSTOMER_PHONE_PREFIX.str_pad((string) $n, 4, '0', STR_PAD_LEFT)],
                ['name' => 'Sim Customer '.$n, 'type' => UserType::Customer, 'locale' => $n % 3 === 0 ? 'ar' : 'en', 'is_active' => true, 'phone_verified_at' => $this->now],
            );
            if (! $user->hasRole(Role::Customer->value)) {
                $user->assignRole(Role::Customer->value);
            }
            Customer::for($user);
            $this->devices->register($user, 'sim-day-device-'.$user->id, 'android', 'customer', null, '1.0.0', $user->locale);
            $this->customers[] = $user;
        }

        foreach ($this->branches->pluck('brand_id')->unique() as $brandId) {
            $this->menus[(int) $brandId] = $this->orderableLines((int) $brandId);
        }

        $this->roles = $this->assignRoles();
    }

    /**
     * @return list<array{product_id: int, option_ids: list<int>}>
     */
    private function orderableLines(int $brandId): array
    {
        $products = $this->tenancy->bypass(fn () => Product::query()
            ->whereHas('category', fn ($q) => $q->where('brand_id', $brandId)->where('is_active', true))
            ->where('is_active', true)
            ->orderBy('id')
            ->get());
        $groups = OptionGroup::query()->whereIn('product_id', $products->modelKeys())->where('min_select', '>', 0)->with('options')->get()->groupBy('product_id');

        return array_values($products->map(fn (Product $product) => [
            'product_id' => $product->id,
            'option_ids' => array_values($groups->get($product->id, new Collection)
                ->flatMap(fn (OptionGroup $group) => $group->options->where('is_active', true)->sortBy('sort')->take($group->min_select)->pluck('id'))
                ->map(fn (mixed $id): int => (int) $id)
                ->all()),
        ])->all());
    }

    /**
     * Which branch plays which part: the burst hits the biggest auto-accept
     * kitchen; the unattended tablet sits at a branch with a sister branch
     * nearby (so rerouting can be seen); another manual branch rejects.
     *
     * @return array{burst: Branch, unattended: Branch, rejecting: Branch, cancelling: Branch}
     */
    private function assignRoles(): array
    {
        $auto = $this->branches->filter(fn (Branch $b) => $this->autoAccepts($b));
        $manual = $this->branches->reject(fn (Branch $b) => $this->autoAccepts($b))->values();

        // run() guarantees at least two active branches, so every role is filled.
        $burst = ($auto->isNotEmpty() ? $auto : $this->branches)->sortByDesc('max_parallel_orders')->firstOrFail();
        $pool = $manual->reject(fn (Branch $b) => $b->id === $burst->id)->values();
        if ($pool->isEmpty()) {
            $pool = $this->branches->reject(fn (Branch $b) => $b->id === $burst->id)->values();
        }

        $unattended = $pool->sortBy(fn (Branch $b) => $this->nearestSisterKm($b))->firstOrFail();
        $rest = $pool->reject(fn (Branch $b) => $b->id === $unattended->id)->values();
        $rejecting = $rest->first() ?? $unattended;
        $cancelling = $rest->skip(1)->first() ?? $rejecting;

        return ['burst' => $burst, 'unattended' => $unattended, 'rejecting' => $rejecting, 'cancelling' => $cancelling];
    }

    private function autoAccepts(Branch $branch): bool
    {
        return $branch->auto_accept || (bool) $this->settings->get('order.auto_accept', $branch->settingScope(), false);
    }

    private function nearestSisterKm(Branch $branch): float
    {
        return (float) ($this->branches
            ->filter(fn (Branch $b) => $b->brand_id === $branch->brand_id && $b->id !== $branch->id)
            ->map(fn (Branch $b) => Geo::distanceKm($branch->lat, $branch->lng, $b->lat, $b->lng))
            ->min() ?? INF);
    }

    private function driverCount(int $orders, int $windowMinutes): int
    {
        $perHour = $orders / $windowMinutes * 60;

        return (int) min(80, max(4, ceil($perHour / 3) + 2));
    }

    // ── The plan ────────────────────────────────────────────────────────

    private function planDay(int $count, int $windowMinutes): void
    {
        $quota = [
            'burst' => max(4, (int) round($count * 0.12)),
            'unattended' => max(1, (int) round($count * 0.04)),
            'reject' => max(2, (int) round($count * 0.06)),
            'cancel' => max(1, (int) round($count * 0.04)),
            'pickup' => max(1, (int) round($count * 0.08)),
        ];
        $quota['normal'] = max(1, $count - array_sum($quota));
        $lateQuota = max(1, (int) round($quota['normal'] * 0.15));
        $window = $windowMinutes * 60;
        $burstAt = (int) round($window * 0.35);

        $normalBranches = $this->branches->reject(fn (Branch $b) => $b->id === $this->roles['unattended']->id)->values();
        foreach ($quota as $kind => $n) {
            for ($i = 0; $i < $n; $i++) {
                [$branch, $offset] = match ($kind) {
                    'burst' => [$this->roles['burst'], $burstAt + mt_rand(0, 90)],
                    'unattended' => [$this->roles['unattended'], (int) round($window * (0.15 + 0.5 * $i / max(1, $n)))],
                    'reject' => [$this->roles['rejecting'], mt_rand(0, $window - 1)],
                    'cancel' => [$this->roles['cancelling'], mt_rand(0, $window - 1)],
                    default => [$normalBranches[mt_rand(0, $normalBranches->count() - 1)], mt_rand(0, $window - 1)],
                };
                [$lat, $lng] = $kind === 'unattended' ? $this->pointNearSister($branch) : $this->pointNear($branch, $kind === 'burst' ? 1.5 : 3.0);

                $this->plan[] = [
                    'at' => $this->start->addSeconds($offset),
                    'kind' => $kind,
                    'branch' => $branch,
                    'late' => $kind === 'normal' && $i < $lateQuota,
                    'customer' => mt_rand(0, count($this->customers) - 1),
                    'lat' => $lat,
                    'lng' => $lng,
                ];
            }
        }

        usort($this->plan, fn (array $a, array $b) => $a['at']->getTimestamp() <=> $b['at']->getTimestamp());
    }

    /**
     * A delivery point inside the branch's zone, 0.4 to $maxKm away.
     *
     * @return array{0: float, 1: float}
     */
    private function pointNear(Branch $branch, float $maxKm): array
    {
        for ($try = 0; $try < 30; $try++) {
            $km = 0.4 + (mt_rand(0, 1000) / 1000) * max(0.1, $maxKm - 0.4) * (1 - $try / 30);
            $angle = deg2rad(mt_rand(0, 359));
            $lat = $branch->lat + ($km / 110.574) * cos($angle);
            $lng = $branch->lng + ($km / (111.320 * cos(deg2rad($branch->lat)))) * sin($angle);
            if ($branch->coversPoint($lat, $lng)) {
                return [round($lat, 6), round($lng, 6)];
            }
        }

        return [$branch->lat + 0.003, $branch->lng + 0.003];
    }

    /**
     * For the unattended branch: a point it serves first that a sister
     * branch also covers, when there is one, so the reroute can happen.
     *
     * @return array{0: float, 1: float}
     */
    private function pointNearSister(Branch $branch): array
    {
        $sisters = $this->branches->filter(fn (Branch $b) => $b->brand_id === $branch->brand_id && $b->id !== $branch->id);
        foreach ($sisters as $sister) {
            foreach ([0.45, 0.4, 0.35, 0.3, 0.25, 0.2] as $f) {
                [$lat, $lng] = Geo::moveTowards($branch->lat, $branch->lng, $sister->lat, $sister->lng, Geo::distanceKm($branch->lat, $branch->lng, $sister->lat, $sister->lng) * $f);
                if ($branch->coversPoint($lat, $lng) && $sister->coversPoint($lat, $lng)) {
                    return [round($lat, 6), round($lng, 6)];
                }
            }
        }

        return $this->pointNear($branch, 2.0);
    }

    // ── The loop ────────────────────────────────────────────────────────

    /**
     * @param  Collection<int, Driver>  $drivers
     */
    private function loop(Collection $drivers, int $windowMinutes): void
    {
        $deadline = $this->start->addMinutes($windowMinutes + self::TAIL_MINUTES);
        $next = 0;
        $last = ['sla' => null, 'triggers' => null, 'anomalies' => null];
        $finishedAt = null;
        $live = $drivers;

        while ($this->now->lessThan($deadline)) {
            $busy = $this->hasOpenOrders();
            $upcoming = $this->plan[$next]['at'] ?? null;
            $step = ! $busy && ($upcoming === null || $upcoming->diffInSeconds($this->now->addSeconds(self::IDLE_STEP_SECONDS), false) <= 0)
                ? self::IDLE_STEP_SECONDS
                : self::STEP_SECONDS;
            $this->now = $this->now->addSeconds($step);
            Date::setTestNow($this->now);

            while (isset($this->plan[$next]) && $this->plan[$next]['at']->lessThanOrEqualTo($this->now)) {
                $this->place($this->plan[$next]);
                $next++;
            }

            $this->kitchenAndCustomers();
            $this->burstStaffing();
            $this->acceptance->sweep($this->now);
            $this->dispatcher->sweep($this->now);
            $live = $this->maybeKillDriver($live, $windowMinutes);
            $this->simulator->tick($live, $step, $this->now);

            if ($this->due($last['sla'], 60)) {
                $this->sla->sweep($this->now);
            }
            if ($this->due($last['triggers'], 300)) {
                $this->ratingRequests->run($this->now);
                $this->welcomes->run($this->now);
            }
            if ($this->due($last['anomalies'], 600)) {
                $this->detectAnomalies();
            }

            if ($next >= count($this->plan) && ! $this->hasOpenOrders()) {
                $finishedAt ??= $this->now;
                if ($this->now->greaterThanOrEqualTo($finishedAt->addMinutes(self::WIND_DOWN_MINUTES))) {
                    break;
                }
            }
        }

        // The scheduler's last word on the day.
        $this->ratingRequests->run($this->now);
        $this->welcomes->run($this->now);
        $this->detectAnomalies();
    }

    /**
     * Ticks a task on its schedule.
     *
     * @param-out CarbonImmutable $last
     */
    private function due(?CarbonImmutable &$last, int $everySeconds): bool
    {
        if ($last !== null && $last->addSeconds($everySeconds)->greaterThan($this->now)) {
            return false;
        }
        $last = $this->now;

        return true;
    }

    private function hasOpenOrders(): bool
    {
        if ($this->orders === []) {
            return false;
        }
        $final = array_map(fn (OrderStatus $s) => $s->value, array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->isFinal()));

        return Order::withoutGlobalScopes()->whereIn('id', array_keys($this->orders))->whereNotIn('status', $final)->exists()
            || $this->ratingsPending();
    }

    // ── Customers ───────────────────────────────────────────────────────

    /**
     * @param  array{at: CarbonImmutable, kind: string, branch: Branch, late: bool, customer: int, lat: float, lng: float}  $planned
     */
    private function place(array $planned): void
    {
        $user = $this->customers[$planned['customer']];
        $pickup = $planned['kind'] === 'pickup';
        $lines = $this->menus[$planned['branch']->brand_id] ?? [];
        if ($lines === []) {
            $this->refused++;

            return;
        }

        for ($try = 0; $try < 3; $try++) {
            $line = $lines[mt_rand(0, count($lines) - 1)];
            $input = [
                'brand_id' => $planned['branch']->brand_id,
                'type' => $pickup ? OrderType::Pickup->value : OrderType::Delivery->value,
                'items' => [['product_id' => $line['product_id'], 'quantity' => mt_rand(1, 3), 'option_ids' => $line['option_ids']]],
                'payment_method' => 'cash',
                'notes' => 'Day simulation',
            ];
            $input += $pickup
                ? ['branch_id' => $planned['branch']->id]
                : ['lat' => $planned['lat'], 'lng' => $planned['lng'], 'address' => ['label' => 'Home', 'street' => 'Simulation St', 'building' => (string) mt_rand(1, 90), 'directions' => 'Simulated customer']];

            try {
                $order = $this->checkout->place($input, $user, 'sim-day-'.Str::uuid())['order'];
            } catch (ValidationException|RouteUnavailable|HttpExceptionInterface $e) {
                $this->say(sprintf('Checkout refused a %s order: %s', $planned['kind'], $e->getMessage()), true);

                continue;
            }

            $branch = Branch::withoutGlobalScopes()->findOrFail($order->branch_id);
            $this->orders[$order->id] = [
                'kind' => $planned['kind'],
                'late' => $planned['late'],
                'late_minutes' => $planned['late'] ? mt_rand(12, 18) : 0,
                'user' => $user,
                'tap_seconds' => mt_rand(20, 50),
                'busy_at_placement' => $branch->effectiveStatus($this->now) === BranchStatus::Busy,
                'rated' => false,
            ];
            $this->say(sprintf('%s placed %s (%s, %s) at %s → %s', $user->name, $order->code, $planned['kind'], $order->type->value, $this->name($branch), $order->refresh()->status->value), true);

            return;
        }

        $this->refused++;
    }

    /**
     * The kitchens' tablets and the customers' own taps, on every step.
     */
    private function kitchenAndCustomers(): void
    {
        if ($this->orders === []) {
            return;
        }

        $open = Order::withoutGlobalScopes()
            ->whereIn('id', array_keys($this->orders))
            ->whereIn('status', [OrderStatus::PendingAcceptance, OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Delivered])
            ->orderBy('id')
            ->get();

        foreach ($open as $order) {
            $note = $this->orders[$order->id];
            try {
                match ($order->status) {
                    OrderStatus::PendingAcceptance => $this->pending($order, $note),
                    OrderStatus::Accepted => $this->since($order->accepted_at, 60) && $this->staff($order, OrderStatus::Preparing),
                    OrderStatus::Preparing => $order->ready_at !== null
                        && $this->now->greaterThanOrEqualTo($order->ready_at->addMinutes($note['late_minutes']))
                        && $this->staff($order, OrderStatus::Ready),
                    OrderStatus::Ready => $order->type->collected() && $this->since($order->ready_actual_at, 240) && $this->staff($order, OrderStatus::Delivered),
                    OrderStatus::Delivered => $this->maybeRate($order, $note),
                    default => null,
                };
            } catch (TransitionDenied $e) {
                $this->say(sprintf('%s: %s', $order->code, $e->getMessage()), true);
            }
        }
    }

    /**
     * @param  array{kind: string, late: bool, late_minutes: int, user: User, tap_seconds: int, busy_at_placement: bool, rated: bool}  $note
     */
    private function pending(Order $order, array $note): void
    {
        $since = $order->pending_since ?? $order->created_at;

        if ($note['kind'] === 'cancel' && $this->since($since, 12)) {
            $this->machine->transition($order, OrderStatus::CancelledByCustomer, Actor::customer($note['user']), ['reason' => 'changed_mind']);
            $this->say(sprintf('Customer cancelled %s before the branch accepted', $order->code));

            return;
        }
        if ($order->branch_id === $this->roles['unattended']->id) {
            return; // nobody is watching this tablet
        }
        if ($note['kind'] === 'reject' && $order->branch_id === $this->roles['rejecting']->id && $this->since($since, 30)) {
            $this->machine->transition($order, OrderStatus::Rejected, Actor::staff($this->kitchen), ['reason' => 'out_of_stock']);
            $this->say(sprintf('%s rejected %s (out of stock)', $this->name($this->roles['rejecting']), $order->code));

            return;
        }
        if ($this->since($since, $note['tap_seconds'])) {
            $this->staff($order, OrderStatus::Accepted);
        }
    }

    private function staff(Order $order, OrderStatus $to): bool
    {
        $this->machine->transition($order, $to, Actor::staff($this->kitchen));

        return true;
    }

    private function since(?CarbonImmutable $moment, int $seconds): bool
    {
        return $moment !== null && $this->now->greaterThanOrEqualTo($moment->addSeconds($seconds));
    }

    /**
     * About half the customers rate, ten minutes after delivery; the first
     * one is disappointed (two stars), so the low-rating alert fires.
     *
     * @param  array{kind: string, late: bool, late_minutes: int, user: User, tap_seconds: int, busy_at_placement: bool, rated: bool}  $note
     */
    private function maybeRate(Order $order, array $note): void
    {
        if ($note['rated'] || $order->delivered_at === null || ! $this->since($order->delivered_at, self::RATE_AFTER_MINUTES * 60)) {
            return;
        }
        $this->orders[$order->id]['rated'] = true;
        if ($this->ratingsGiven > 0 && mt_rand(0, 1) === 0) {
            return;
        }

        $stars = $this->ratingsGiven === 0 ? 2 : mt_rand(4, 5);
        $customer = Customer::query()->findOrFail($order->customer_id);
        $rating = $this->ratings->rate(
            $order,
            $customer,
            $stars,
            Ratings::wantsDeliveryStars($order) ? max($stars, mt_rand(3, 5)) : null,
            [],
            $stars <= 2 ? 'Arrived cold (simulated)' : null,
            $this->now,
        );
        $this->followUp->handle($rating, $order, $customer);
        $this->ratingsGiven++;
        $this->say(sprintf('%s rated %s %d★', $note['user']->name, $order->code, $stars), true);
    }

    /** Delivered orders whose customers haven't decided on rating yet. */
    private function ratingsPending(): bool
    {
        $undecided = array_keys(array_filter($this->orders, fn (array $note) => ! $note['rated']));

        return $undecided !== [] && Order::withoutGlobalScopes()
            ->whereIn('id', $undecided)
            ->where('status', OrderStatus::Delivered)
            ->exists();
    }

    // ── Scenarios ───────────────────────────────────────────────────────

    /**
     * A short-staffed kitchen at the burst branch: for 25 minutes around
     * the burst it can cook fewer orders at once, so the overload guard
     * has to react (busy mode, longer ETAs).
     */
    private function burstStaffing(): void
    {
        $burst = array_values(array_filter($this->plan, fn (array $p) => $p['kind'] === 'burst'));
        if ($burst === []) {
            return;
        }
        $from = $burst[0]['at']->subSeconds(30);
        $until = $from->addMinutes(25);
        $branch = $this->roles['burst'];

        if ($this->burstDone) {
            return;
        }
        if ($this->burstCapacity === null && $this->now->greaterThanOrEqualTo($from) && $this->now->lessThan($until)) {
            $this->burstCapacity = (int) $branch->max_parallel_orders;
            $reduced = max(2, count($burst) - 1);
            Branch::withoutGlobalScopes()->whereKey($branch->id)->update(['max_parallel_orders' => $reduced]);
            $this->say(sprintf('%s is short-staffed: %d orders at once instead of %d; %d orders arrive in 90 s', $this->name($branch), $reduced, $this->burstCapacity, count($burst)));
        } elseif ($this->burstCapacity !== null && $this->now->greaterThanOrEqualTo($until)) {
            $this->restoreBurstCapacity();
            $this->say(sprintf('%s is fully staffed again', $this->name($branch)));
        }
    }

    private function restoreBurstCapacity(): void
    {
        if ($this->burstCapacity !== null) {
            Branch::withoutGlobalScopes()->whereKey($this->roles['burst']->id)->update(['max_parallel_orders' => $this->burstCapacity]);
            $this->burstCapacity = null;
            $this->burstDone = true;
        }
    }

    /**
     * Once a quarter into the day, the first driver heading to a branch
     * loses their phone: no more locations, so the dispatcher has to take
     * the trip back and give it to someone else.
     *
     * @param  Collection<int, Driver>  $live
     * @return Collection<int, Driver>
     */
    private function maybeKillDriver(Collection $live, int $windowMinutes): Collection
    {
        if ($this->deadDriver !== null || $this->now->lessThan($this->start->addMinutes((int) round($windowMinutes * 0.25)))) {
            return $live;
        }

        $trip = Trip::withoutGlobalScopes()
            ->whereIn('driver_id', $live->map(fn (Driver $d) => $d->id)->all())
            ->where('status', TripStatus::Assigned)
            ->orderBy('id')
            ->first();
        if ($trip === null) {
            return $live;
        }

        $driver = $live->firstOrFail(fn (Driver $d) => $d->id === $trip->driver_id);
        $this->deadDriver = ['driver' => $driver, 'trip' => $trip->id, 'at' => $this->now];
        $this->say(sprintf('Driver #%d went silent on the way to the branch (trip #%d)', $driver->id, $trip->id));

        return $live->reject(fn (Driver $d) => $d->id === $driver->id)->values();
    }

    private function detectAnomalies(): void
    {
        try {
            $this->anomalyAlerts += $this->anomalies->sweep($this->now);
            $this->anomalyRuns++;
        } catch (Throwable $e) {
            $this->anomalyError = $e->getMessage();
        }
    }

    // ── What happened ───────────────────────────────────────────────────

    private function listen(): void
    {
        Event::listen(OrderAcceptanceEscalated::class, function (OrderAcceptanceEscalated $e) {
            if ($this->recording && $e->level >= OrderAcceptanceEscalated::MANAGER && isset($this->orders[$e->order->id])) {
                $this->seen['escalated'][] = $e->order->id;
                $this->say(sprintf('Escalated %s to the branch manager after %d s', $e->order->code, $e->waitingSeconds));
            }
        });
        Event::listen(BranchStatusChanged::class, function (BranchStatusChanged $e) {
            if ($this->recording && in_array($e->reason, ['busy', 'overloaded'], true)) {
                $this->seen['busy'][] = $e->branch->id.':'.$e->reason;
                $this->say(sprintf('Overload guard: %s is %s (%d orders in the kitchen)', $this->name($e->branch), $e->reason, $e->load));
            }
        });
        Event::listen(TripWithdrawn::class, function (TripWithdrawn $e) {
            if ($this->recording) {
                $this->seen['withdrawn'][] = ['trip' => $e->tripId, 'reason' => $e->reason->value];
                $this->say(sprintf('Dispatcher took trip #%d back (%s)', $e->tripId, $e->reason->value));
            }
        });
        Event::listen(ManagerAlertRaised::class, function (ManagerAlertRaised $e) {
            if ($this->recording) {
                $this->seen['manager_alerts'][$e->kind] = ($this->seen['manager_alerts'][$e->kind] ?? 0) + 1;
            }
        });
    }

    private function report(Company $company, int $drivers): DayReport
    {
        $ids = array_keys($this->orders);
        $orders = Order::withoutGlobalScopes()->whereIn('id', $ids)->orderBy('id')->get()->keyBy('id');
        $byKind = fn (string $kind) => $orders->filter(fn (Order $o) => $this->orders[$o->id]['kind'] === $kind);

        $systemAccepts = $ids === [] ? collect() : DB::table('order_events')
            ->whereIn('order_id', $ids)
            ->where('to_status', OrderStatus::Accepted->value)
            ->where('actor_type', ActorType::System->value)
            ->pluck('order_id')->map(fn (mixed $id) => (int) $id)->unique();
        $accepted = $orders->filter(fn (Order $o) => $o->accepted_at !== null);
        $acceptSeconds = $accepted->map(fn (Order $o) => (int) $o->created_at->diffInSeconds($o->accepted_at))->all();
        sort($acceptSeconds);

        $deliveries = $orders->filter(fn (Order $o) => $o->type === OrderType::Delivery && $o->status === OrderStatus::Delivered);
        $onTime = $deliveries->filter(fn (Order $o) => $o->promised_at !== null && $o->delivered_at !== null && $o->delivered_at->lessThanOrEqualTo($o->promised_at));
        $final = $orders->filter(fn (Order $o) => $o->status->isFinal());

        $rerouted = $ids === [] ? 0 : DB::table('order_events')->whereIn('order_id', $ids)->where('type', 'rerouted')->distinct()->count('order_id');
        $apologised = $orders->filter(fn (Order $o) => $o->status === OrderStatus::CancelledByBranch && $o->cancel_reason === 'not_accepted')->count();

        $busyOrders = $orders->filter(fn (Order $o) => $this->orders[$o->id]['busy_at_placement']);
        $busyExtra = (int) $this->settings->get('order.busy_extra_minutes', $this->roles['burst']->settingScope(), 15);
        $busyCarried = $busyOrders->filter(fn (Order $o) => (int) $o->predicted_prep_min >= $busyExtra)->count();

        $dead = $this->deadDriver;
        $withdrawnDead = $dead !== null && collect($this->seen['withdrawn'])->contains(fn (array $w) => $w['trip'] === $dead['trip'] && $w['reason'] === WithdrawReason::DriverOffline->value);
        // A withdrawn trip goes back to the pool as it is: same trip, new driver.
        $deadTrip = $dead === null ? null : Trip::withoutGlobalScopes()->find($dead['trip']);
        $deadTripOrders = $dead === null ? collect() : $orders->filter(fn (Order $o) => $o->trip_id === $dead['trip']);
        $reassignedDone = $deadTrip !== null && $deadTrip->driver_id !== null && $deadTrip->driver_id !== $dead['driver']->id
            && $deadTripOrders->isNotEmpty() && $deadTripOrders->every(fn (Order $o) => $o->status === OrderStatus::Delivered);

        $alerts = ControlTowerAlert::withoutGlobalScopes()->where('company_id', $company->id)->where('created_at', '>=', $this->start)->get();
        // Every trigger decision is recorded, sent or held back (quiet hours, caps).
        $marketing = $this->customers === [] ? collect() : DB::table('marketing_trigger_attempts')
            ->whereIn('customer_id', Customer::query()->whereIn('user_id', array_map(fn (User $u) => $u->id, $this->customers))->pluck('id'))
            ->where('attempted_at', '>=', $this->start)
            ->get(['trigger', 'outcome'])
            ->map(fn (object $row): string => sprintf('%s %s', $row->trigger ?? '?', $row->outcome ?? '?'));
        $points = $ids === [] ? 0 : DB::table('loyalty_ledger')->whereIn('order_id', $orders->filter(fn (Order $o) => $o->status === OrderStatus::Delivered)->modelKeys())->where('type', LedgerType::Earn->value)->where('points', '>', 0)->distinct()->count('order_id');
        $rejected = $byKind('reject')->filter(fn (Order $o) => $o->status === OrderStatus::Rejected)->count();
        $cancelled = $byKind('cancel')->filter(fn (Order $o) => $o->status === OrderStatus::CancelledByCustomer)->count();
        $manual = $deliveries->filter(fn (Order $o) => $o->trip_id === null)->count();

        $checks = [
            new DayCheck('auto_accept', 'Auto-accept', $systemAccepts->isNotEmpty(),
                sprintf('%d of %d accepted orders went straight to the kitchen', $systemAccepts->count(), $accepted->count())),
            new DayCheck('auto_dispatch', 'Auto-dispatch', $deliveries->isNotEmpty() && $manual === 0,
                sprintf('%d deliveries, all planned, offered and delivered by drivers without a manual step%s', $deliveries->count(), $manual > 0 ? sprintf(' (%d without a trip)', $manual) : '')),
            new DayCheck('escalation', 'Acceptance escalation', array_unique($this->seen['escalated']) !== [],
                sprintf('%d unaccepted order(s) escalated to the manager', count(array_unique($this->seen['escalated'])))),
            new DayCheck('reroute', 'Unaccepted reroute or apology', $rerouted + $apologised > 0,
                sprintf('%d rerouted to a sister branch, %d cancelled with an apology voucher', $rerouted, $apologised)),
            new DayCheck('busy_mode', 'Busy mode under load', $this->seen['busy'] !== [] && ($busyOrders->isEmpty() || $busyCarried > 0),
                sprintf('guard changes: %s; %d order(s) quoted while busy, %d carrying the +%d min busy extra', $this->seen['busy'] === [] ? 'none' : implode(', ', array_unique($this->seen['busy'])), $busyOrders->count(), $busyCarried, $busyExtra)),
            new DayCheck('reassignment', 'Driver reassignment', $withdrawnDead && $reassignedDone,
                $dead === null ? 'no driver went silent (no trip was assigned in time)' : sprintf('trip #%d taken back from driver #%d (%s) and delivered by another driver: %s', $dead['trip'], $dead['driver']->id, $withdrawnDead ? 'driver_offline' : 'not withdrawn', $reassignedDone ? 'yes' : 'no')),
            new DayCheck('sla', 'Late-order SLA alerts', ($this->seen['manager_alerts'][ManagerAlerts::SLA_BREACH] ?? 0) > 0,
                sprintf('%d late order(s) reported to branch managers', $this->seen['manager_alerts'][ManagerAlerts::SLA_BREACH] ?? 0)),
            new DayCheck('control_tower', 'Control tower alerts', $alerts->isNotEmpty(),
                $alerts->isEmpty() ? 'no alerts' : $alerts->countBy(fn (ControlTowerAlert $a) => $a->kind->value)->map(fn (int $n, string $kind) => "{$kind} ×{$n}")->implode(', ')),
            new DayCheck('anomalies', 'Anomaly detection run', $this->anomalyRuns > 0 && $this->anomalyError === null,
                $this->anomalyError ?? sprintf('%d run(s), %d alert(s) raised', $this->anomalyRuns, $this->anomalyAlerts)),
            new DayCheck('marketing', 'Marketing triggers', $marketing->isNotEmpty(),
                $marketing->isEmpty() ? 'no trigger fired' : $marketing->countBy()->map(fn (int $n, string $k) => "{$k} ×{$n}")->implode(', ')),
            new DayCheck('loyalty', 'Loyalty points on delivery', $points > 0,
                sprintf('%d delivered order(s) earned points', $points)),
            new DayCheck('rejections', 'Rejections and cancellations', $rejected > 0 && $cancelled > 0,
                sprintf('%d rejected by the branch, %d cancelled by customers', $rejected, $cancelled)),
            new DayCheck('ratings', 'Ratings and low-rating alert', $this->ratingsGiven > 0 && ($this->seen['manager_alerts'][ManagerAlerts::LOW_RATING] ?? 0) > 0,
                sprintf('%d rating(s), %d low-rating alert(s)', $this->ratingsGiven, $this->seen['manager_alerts'][ManagerAlerts::LOW_RATING] ?? 0)),
            new DayCheck('finished', 'Every order finished', $orders->isNotEmpty() && $final->count() === $orders->count(),
                sprintf('%d of %d orders reached a final state', $final->count(), $orders->count())),
        ];

        return new DayReport($checks, [
            'orders_planned' => count($this->plan),
            'orders_placed' => $orders->count(),
            'refused_at_checkout' => $this->refused,
            'delivered' => $orders->filter(fn (Order $o) => $o->status === OrderStatus::Delivered)->count(),
            'cancelled' => $orders->filter(fn (Order $o) => $o->status->isCancellation() || $o->status === OrderStatus::FailedDelivery)->count(),
            'accepted' => $accepted->count(),
            'auto_accepted' => $systemAccepts->count(),
            'auto_accept_pct' => $accepted->isEmpty() ? null : round($systemAccepts->count() * 100 / $accepted->count(), 1),
            'accept_p50_s' => self::percentile($acceptSeconds, 50),
            'accept_p95_s' => self::percentile($acceptSeconds, 95),
            'on_time_pct' => $deliveries->isEmpty() ? null : round($onTime->count() * 100 / $deliveries->count(), 1),
            'drivers' => $drivers,
            'simulated_minutes' => (int) round($this->start->diffInSeconds($this->now) / 60),
        ]);
    }

    /**
     * Nearest-rank percentile of sorted values.
     *
     * @param  list<int>  $sorted
     */
    public static function percentile(array $sorted, int $p): ?int
    {
        if ($sorted === []) {
            return null;
        }
        $rank = (int) max(1, ceil($p / 100 * count($sorted)));

        return $sorted[min(count($sorted), $rank) - 1];
    }

    private function name(Branch $branch): string
    {
        return $branch->brand->localized('name', 'en').' '.$branch->localized('name', 'en');
    }

    private function say(string $line, bool $verbose = false): void
    {
        ($this->log)(sprintf('%s%s|%s', $verbose ? 'v' : ' ', $this->elapsed(), $line));
    }

    private function elapsed(): string
    {
        $seconds = isset($this->start) ? max(0, (int) $this->start->diffInSeconds($this->now ?? $this->start)) : 0;

        return sprintf('+%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }
}
