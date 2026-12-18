<?php

namespace App\Console\Commands;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Company;
use App\Domain\Dispatch\Dispatcher;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Enums\WithdrawReason;
use App\Domain\Dispatch\Events\DispatchAlert;
use App\Domain\Dispatch\Events\OfferMade;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\ShiftService;
use App\Domain\Dispatch\Simulation\Simulator;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Checkout;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Routing\RouteUnavailable;
use App\Domain\Orders\Support\Actor;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The "zero manual clicks" demo, on a simulated clock so it finishes in
 * seconds: a customer orders from the demo branch, the branch accepts and
 * later marks it ready, and from there the dispatcher and simulated
 * drivers do everything: offer, accept, arrive, pickup, arrive, deliver
 * with the customer's code.
 */
class DispatchDemo extends Command
{
    protected $signature = 'dispatch:demo
        {--drivers=3 : Simulated drivers near the branch}
        {--prep=4 : Minutes until the kitchen marks the order ready}';

    protected $description = 'Place one delivery order on the demo branch and run dispatch until it is delivered';

    /** Simulated seconds per loop. */
    private const STEP_SECONDS = 2;

    /** The dispatcher runs every 10 s, as in production. */
    private const TICK_SECONDS = 10;

    /** Give up after this much simulated time. */
    private const LIMIT_MINUTES = 90;

    private CarbonImmutable $start;

    public function __construct(private readonly TripFlow $flow, private readonly ShiftService $shifts)
    {
        parent::__construct();
    }

    public function handle(Dispatcher $dispatcher, Simulator $simulator, Checkout $checkout, OrderStateMachine $machine): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('The demo creates orders and drivers; it never runs in production.');

            return self::FAILURE;
        }

        $company = $this->demoCompany();
        $branch = Branch::withoutGlobalScopes()->with('brand')->where('slug', 'burger-house-west-bay')->first();
        $customer = User::query()->where('phone', '+97455000007')->first();
        $staff = User::query()->where('phone', '+97455000004')->first();
        if ($company === null || $branch === null || $customer === null || $staff === null) {
            $this->error('The demo data is incomplete. Run: php artisan migrate:fresh --seed');

            return self::FAILURE;
        }

        $this->start = $this->openingMoment($branch, CarbonImmutable::now()->startOfSecond());
        $now = $this->start;
        Date::setTestNow($now);
        $this->info(sprintf('Dispatch demo at %s (%s, simulated clock).', $branch->localized('name', 'en'), $now->setTimezone($branch->timezone)->format('D H:i')));

        try {
            $simulator->onEvent(fn (string $line) => $this->event($line));
            $drivers = $simulator->ensureDrivers($company, max(1, min(10, (int) $this->option('drivers'))));
            $this->sendHome($drivers, $now);
            $simulator->bringOnline($drivers, new Collection([$branch]), $now);

            $order = $this->placeOrder($checkout, $branch, $customer);
            $this->listen($order);
            $this->event(sprintf('Customer placed order %s (%s %s, cash) at %s', $order->code, $order->currency, number_format($order->total / 100, 2), $order->branch()->value('name_en')));

            $order->refresh();
            if ($order->status === OrderStatus::PendingAcceptance) {
                $machine->transition($order, OrderStatus::Accepted, Actor::staff($staff), ['prep_minutes' => $this->prepMinutes()]);
            }
            $machine->transition($order->refresh(), OrderStatus::Preparing, Actor::staff($staff));
            $readyAt = $now->addMinutes($this->prepMinutes());

            $deadline = $now->addMinutes(self::LIMIT_MINUTES);
            $sinceTick = self::TICK_SECONDS;
            while ($now->lessThan($deadline)) {
                $now = $now->addSeconds(self::STEP_SECONDS);
                Date::setTestNow($now);

                $order->refresh();
                if ($order->status === OrderStatus::Preparing && $now->greaterThanOrEqualTo($readyAt)) {
                    $machine->transition($order, OrderStatus::Ready, Actor::staff($staff));
                }

                $sinceTick += self::STEP_SECONDS;
                if ($sinceTick >= self::TICK_SECONDS) {
                    $sinceTick = 0;
                    $dispatcher->sweep($now);
                }

                $simulator->tick($drivers, self::STEP_SECONDS, $now);

                if ($order->refresh()->status->isFinal()) {
                    break;
                }
            }

            $simulator->stop($drivers, $now);

            return $this->summary($order->refresh());
        } finally {
            Date::setTestNow();
        }
    }

    private function demoCompany(): ?Company
    {
        $company = Company::query()->where('slug', 'saffron-table')->first();
        if ($company === null) {
            $this->warn('No demo data yet: seeding it.');
            $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
            $company = Company::query()->where('slug', 'saffron-table')->first();
        }

        return $company;
    }

    /** The next moment the branch takes orders (now, if it already does). */
    private function openingMoment(Branch $branch, CarbonImmutable $now): CarbonImmutable
    {
        $moment = $now;
        for ($i = 0; $i < 7 * 24 * 4 && ! $branch->acceptsOrdersAt($moment); $i++) {
            $moment = $moment->addMinutes(15)->startOfMinute();
        }

        return $branch->acceptsOrdersAt($moment) ? $moment : $now;
    }

    /**
     * Simulated drivers left mid-trip by an earlier run start fresh.
     *
     * @param  Collection<int, Driver>  $drivers
     */
    private function sendHome(Collection $drivers, CarbonImmutable $now): void
    {
        foreach ($drivers as $driver) {
            $trip = $driver->activeTrip();
            if ($trip !== null && in_array($trip->status, [TripStatus::Assigned, TripStatus::AtBranch], true)) {
                $this->flow->withdraw($trip, WithdrawReason::Manual, $now);
            }
            if ($driver->refresh()->activeTrip() === null) {
                $this->shifts->forceOffline($driver, $now);
            }
        }
    }

    /**
     * A cash delivery about 2 km from the branch, through the real checkout.
     */
    private function placeOrder(Checkout $checkout, Branch $branch, User $customer): Order
    {
        $lat = $branch->lat + 0.012;
        $lng = $branch->lng + 0.014;

        $products = app(TenantContext::class)->bypass(fn () => Product::query()
            ->whereHas('category', fn ($q) => $q->where('brand_id', $branch->brand_id))
            ->where('is_active', true)
            ->orderBy('id')
            ->get());

        foreach ($products as $product) {
            $optionIds = OptionGroup::query()->where('product_id', $product->id)->where('min_select', '>', 0)->with('options')->get()
                ->flatMap(fn (OptionGroup $group) => $group->options->where('is_active', true)->sortBy('sort')->take($group->min_select)->pluck('id'))
                ->map(fn (mixed $id): int => (int) $id)
                ->values()
                ->all();

            try {
                return $checkout->place([
                    'brand_id' => $branch->brand_id,
                    'type' => 'delivery',
                    'lat' => $lat,
                    'lng' => $lng,
                    'items' => [['product_id' => $product->id, 'quantity' => 2, 'option_ids' => $optionIds]],
                    'payment_method' => 'cash',
                    'address' => ['label' => 'Home', 'street' => 'Tahlia St', 'building' => '12', 'floor' => '2', 'directions' => 'Gate 3, ring twice'],
                    'notes' => 'Dispatch demo',
                ], $customer, 'dispatch-demo-'.Str::uuid())['order'];
            } catch (ValidationException|RouteUnavailable $e) {
                $this->line(sprintf('  <fg=gray>%s skipped: %s</>', $product->name_en, $e->getMessage()), verbosity: 'v');
            }
        }

        throw new \RuntimeException('No product of the demo brand could be ordered at the demo branch.');
    }

    private function listen(Order $order): void
    {
        Event::listen(OrderStatusChanged::class, function (OrderStatusChanged $e) use ($order) {
            if ($e->order->id === $order->id) {
                $this->event(sprintf('Order %s → %s', $order->code, $e->to->value));
            }
        });
        Event::listen(OfferMade::class, function (OfferMade $e) {
            $this->event(sprintf('Dispatcher offered trip #%d (offer #%d, expires in %d s)', $e->tripId, $e->offerId, (int) ($e->offer['timeout_s'] ?? 0)));
        });
        Event::listen(DispatchAlert::class, function (DispatchAlert $e) {
            $this->event(sprintf('HQ alert on trip #%d: %s', $e->tripId, $e->reason->value));
        });
    }

    private function summary(Order $order): int
    {
        $this->newLine();
        if ($order->status !== OrderStatus::Delivered) {
            $this->error(sprintf('Order %s ended as %s.', $order->code, $order->status->value));

            return self::FAILURE;
        }

        $trip = Trip::withoutGlobalScopes()->findOrFail($order->trip_id);
        $this->info(sprintf(
            'Delivered %s %s after the order with proof "%s"; trip #%d paid %s %s for %.1f km. No manual dispatch steps.',
            $order->code,
            $this->elapsed(CarbonImmutable::now()),
            $order->proof_method,
            $trip->id,
            $order->currency,
            number_format($trip->earnings / 100, 2),
            (float) $trip->distance_km,
        ));

        return self::SUCCESS;
    }

    private function prepMinutes(): int
    {
        return max(1, min(60, (int) $this->option('prep')));
    }

    private function event(string $line): void
    {
        $this->line(sprintf('  <fg=gray>%s</>  %s', $this->elapsed(CarbonImmutable::now()), $line));
    }

    private function elapsed(CarbonImmutable $now): string
    {
        $seconds = max(0, $this->start->diffInSeconds($now, false));

        return sprintf('+%02d:%02d', intdiv((int) $seconds, 60), (int) $seconds % 60);
    }
}
