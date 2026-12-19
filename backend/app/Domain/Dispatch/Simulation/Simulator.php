<?php

namespace App\Domain\Dispatch\Simulation;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Company;
use App\Domain\Dispatch\DispatchError;
use App\Domain\Dispatch\Enums\NextAction;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Enums\ProofMethod;
use App\Domain\Dispatch\Geo;
use App\Domain\Dispatch\LocationIngest;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\Presenters\TripPresenter;
use App\Domain\Dispatch\ShiftService;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

/**
 * Simulated drivers for demos and load checks. They go through the same
 * domain services the driver API uses: location ingest, accept, arrive,
 * pickup, deliver (with the order's OTP, and the total for cash).
 *
 * Each tick moves every driver in a straight line towards their target at
 * platform.dispatch.speed_kmh, accepts offers after a random 2–8 s, and
 * takes the next step of their trip once they get there.
 */
final class Simulator
{
    /** Close enough to count as "there". */
    public const ARRIVAL_KM = 0.05;

    /** @var array<int, CarbonImmutable> when each driver will accept their open offer */
    private array $acceptAt = [];

    /** @var Closure(string): void */
    private Closure $log;

    public function __construct(
        private readonly TripFlow $flow,
        private readonly ShiftService $shifts,
        private readonly LocationIngest $locations,
    ) {
        $this->log = static function (string $line): void {};
    }

    /**
     * @param  Closure(string): void  $log  receives one line per event
     */
    public function onEvent(Closure $log): self
    {
        $this->log = $log;

        return $this;
    }

    /**
     * Create (or reuse) "Sim Driver N" with phone +96650999NNNN.
     *
     * @return Collection<int, Driver>
     */
    public function ensureDrivers(Company $company, int $count): Collection
    {
        $drivers = new Collection;
        for ($n = 1; $n <= $count; $n++) {
            $user = User::query()->firstOrCreate(
                ['phone' => '+96650999'.str_pad((string) $n, 4, '0', STR_PAD_LEFT)],
                ['name' => 'Sim Driver '.$n, 'type' => UserType::Driver, 'locale' => 'en', 'is_active' => true, 'phone_verified_at' => CarbonImmutable::now()],
            );
            if (! $user->hasRole(Role::Driver->value)) {
                $user->assignRole(Role::Driver->value);
            }

            $driver = Driver::withoutGlobalScopes()->firstOrCreate(
                ['user_id' => $user->id],
                ['company_id' => $company->id, 'rating' => round(4.5 + 0.1 * ($n % 6), 2)],
            );
            if ($driver->company_id !== $company->id) {
                $driver->forceFill(['company_id' => $company->id])->save();
            }
            $drivers->push($driver->refresh());
        }

        return $drivers;
    }

    /**
     * Put drivers online a short ride away from the branches (round robin).
     *
     * @param  Collection<int, Driver>  $drivers
     * @param  Collection<int, Branch>  $branches
     */
    public function bringOnline(Collection $drivers, Collection $branches, CarbonImmutable $now): void
    {
        if ($branches->isEmpty()) {
            return;
        }

        foreach ($drivers->values() as $i => $driver) {
            $branch = $branches->values()[$i % $branches->count()];
            $angle = deg2rad(($i * 137) % 360);
            $km = 0.6 + 0.35 * ($i % 4);
            $lat = $branch->lat + ($km / 110.574) * cos($angle);
            $lng = $branch->lng + ($km / (111.320 * cos(deg2rad($branch->lat)))) * sin($angle);

            if (! $driver->active) {
                $driver->forceFill(['active' => true])->save();
            }
            if ($driver->status === DriverStatus::Offline) {
                $this->shifts->goOnline($driver, $now);
            }
            $this->report($driver, $lat, $lng, null, 0.0, $now);
            ($this->log)(sprintf('%s online near %s', $this->name($driver), $branch->localized('name', 'en')));
        }
    }

    /**
     * Advance every driver by $seconds of simulated time.
     *
     * @param  Collection<int, Driver>  $drivers
     */
    public function tick(Collection $drivers, int $seconds, CarbonImmutable $now): void
    {
        foreach ($drivers as $driver) {
            $driver->refresh();
            if ($driver->status === DriverStatus::Offline || ! $driver->hasLocation()) {
                continue;
            }

            try {
                $this->step($driver, $seconds, $now);
            } catch (DispatchError $e) {
                ($this->log)(sprintf('%s: %s', $this->name($driver), $e->getMessage()));
            }
        }
    }

    /**
     * Idle drivers go offline; drivers mid-trip stay on.
     *
     * @param  Collection<int, Driver>  $drivers
     */
    public function stop(Collection $drivers, CarbonImmutable $now): void
    {
        foreach ($drivers as $driver) {
            $driver->refresh();
            if ($driver->status === DriverStatus::Available) {
                $this->shifts->goOffline($driver, $now);
                ($this->log)(sprintf('%s offline', $this->name($driver)));
            }
        }
    }

    private function step(Driver $driver, int $seconds, CarbonImmutable $now): void
    {
        $trip = $driver->activeTrip();
        if ($trip === null) {
            $this->answerOffer($driver, $now);
            $this->report($driver, (float) $driver->last_lat, (float) $driver->last_lng, $driver->last_heading, 0.0, $now);

            return;
        }

        $orders = $this->flow->orders($trip);
        $branch = Branch::withoutGlobalScopes()->findOrFail($trip->branch_id);

        match (TripPresenter::nextAction($trip, $orders)) {
            NextAction::ArriveBranch => $this->moveThen($driver, $branch->lat, $branch->lng, $seconds, $now, function () use ($driver, $trip, $branch, $now) {
                $this->flow->arrivedAtBranch($driver, $trip, $now);
                ($this->log)(sprintf('%s at %s (trip #%d)', $this->name($driver), $branch->localized('name', 'en'), $trip->id));
            }),
            NextAction::WaitReady => $this->stay($driver, $now),
            NextAction::Pickup => $this->pickup($driver, $trip, $orders, $now),
            NextAction::ArriveCustomer => $this->toCustomer($driver, $orders, $seconds, $now),
            NextAction::Deliver => $this->deliver($driver, $orders, $now),
            NextAction::Done => $this->stay($driver, $now),
        };
    }

    private function answerOffer(Driver $driver, CarbonImmutable $now): void
    {
        $offer = DriverOffer::query()
            ->where('driver_id', $driver->id)
            ->where('status', OfferStatus::Pending)
            ->where('expires_at', '>', $now)
            ->latest('id')
            ->first();
        if ($offer === null) {
            unset($this->acceptAt[$driver->id]);

            return;
        }

        if (! isset($this->acceptAt[$driver->id])) {
            // mt_rand, so a seeded day (simulate:day --seed) plays out the same every run.
            $this->acceptAt[$driver->id] = $now->addSeconds(mt_rand(2, 8));
            ($this->log)(sprintf('%s offered trip #%d (%s, ETA %d min)', $this->name($driver), $offer->trip_id, $this->money($offer->earnings), (int) ceil($offer->eta_to_branch_s / 60)));
        }
        if ($now->lessThan($this->acceptAt[$driver->id])) {
            return;
        }

        unset($this->acceptAt[$driver->id]);
        $trip = $this->flow->accept($driver, $offer, $now);
        ($this->log)(sprintf('%s accepted trip #%d', $this->name($driver), $trip->id));
    }

    /**
     * @param  list<Order>  $orders
     */
    private function pickup(Driver $driver, Trip $trip, array $orders, CarbonImmutable $now): void
    {
        $this->flow->pickup($driver, $trip, array_map(fn (Order $o) => $o->code, $orders), $now);
        ($this->log)(sprintf('%s picked up %s', $this->name($driver), implode(', ', array_map(fn (Order $o) => $o->code, $orders))));
        $this->stay($driver, $now);
    }

    /**
     * @param  list<Order>  $orders
     */
    private function toCustomer(Driver $driver, array $orders, int $seconds, CarbonImmutable $now): void
    {
        $stop = $this->currentStop($orders);
        if ($stop === null) {
            return;
        }

        $this->moveThen($driver, (float) $stop->delivery_lat, (float) $stop->delivery_lng, $seconds, $now, function () use ($driver, $stop, $now) {
            $this->flow->arrivedAtCustomer($driver, $stop, $now);
            ($this->log)(sprintf('%s arrived at the customer of %s', $this->name($driver), $stop->code));
        });
    }

    /**
     * @param  list<Order>  $orders
     */
    private function deliver(Driver $driver, array $orders, CarbonImmutable $now): void
    {
        $stop = $this->currentStop($orders);
        if ($stop === null) {
            return;
        }

        $cash = $stop->payment_method === PaymentMethod::Cash ? $stop->total : null;
        $trip = $this->flow->deliver($driver, $stop, ProofMethod::Otp, $stop->delivery_otp, null, $cash, $now);
        ($this->log)(sprintf('%s delivered %s with the code%s', $this->name($driver), $stop->code, $cash === null ? '' : ', collected '.$this->money($cash)));
        if ($trip->completed_at !== null) {
            ($this->log)(sprintf('%s finished trip #%d, earned %s', $this->name($driver), $trip->id, $this->money($trip->earnings)));
        }
        $this->stay($driver, $now);
    }

    /**
     * @param  Closure(): void  $arrived
     */
    private function moveThen(Driver $driver, float $lat, float $lng, int $seconds, CarbonImmutable $now, Closure $arrived): void
    {
        $fromLat = (float) $driver->last_lat;
        $fromLng = (float) $driver->last_lng;

        if (Geo::distanceKm($fromLat, $fromLng, $lat, $lng) <= self::ARRIVAL_KM) {
            $arrived();
            $this->stay($driver, $now);

            return;
        }

        // Straight-line progress, so the trip takes as long as its ETA says.
        $km = Geo::speedKmh() / Geo::roadFactor() * $seconds / 3600;
        [$nextLat, $nextLng] = Geo::moveTowards($fromLat, $fromLng, $lat, $lng, $km);
        $heading = (int) round(Geo::bearing($fromLat, $fromLng, $lat, $lng)) % 360;
        $this->report($driver, $nextLat, $nextLng, $heading, Geo::speedKmh(), $now);

        if (Geo::distanceKm($nextLat, $nextLng, $lat, $lng) <= self::ARRIVAL_KM) {
            $arrived();
        }
    }

    private function stay(Driver $driver, CarbonImmutable $now): void
    {
        $driver->refresh();
        if ($driver->status !== DriverStatus::Offline && $driver->hasLocation()) {
            $this->report($driver, (float) $driver->last_lat, (float) $driver->last_lng, $driver->last_heading, 0.0, $now);
        }
    }

    private function report(Driver $driver, float $lat, float $lng, ?int $heading, float $speed, CarbonImmutable $now): void
    {
        $this->locations->ingest($driver, [[
            'lat' => $lat,
            'lng' => $lng,
            'accuracy' => 5.0,
            'speed' => $speed,
            'heading' => $heading,
            'battery' => 80,
            'recorded_at' => $now,
        ]], $now);
    }

    /**
     * @param  list<Order>  $orders
     */
    private function currentStop(array $orders): ?Order
    {
        foreach ($orders as $order) {
            if (! $order->status->isFinal()) {
                return $order;
            }
        }

        return null;
    }

    private function name(Driver $driver): string
    {
        return (string) User::query()->whereKey($driver->user_id)->value('name');
    }

    private function money(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }
}
