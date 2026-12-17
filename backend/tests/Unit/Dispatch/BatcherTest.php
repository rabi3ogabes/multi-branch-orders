<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\Batcher;
use App\Domain\Dispatch\DispatchSettings;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;

beforeEach(function () {
    config(['platform.dispatch.road_factor' => 1.3, 'platform.dispatch.speed_kmh' => 25]);
    $this->batcher = new Batcher;
    $this->branch = (new Branch)->forceFill(['id' => 1, 'lat' => 24.7000, 'lng' => 46.7000]);
    $this->now = CarbonImmutable::parse('2026-12-18T12:00:00Z');
    $this->settings = fn (int $maxOrders = 3, int $detour = 8) => new DispatchSettings(
        offerTimeoutSeconds: 30, searchRadiusKm: 5, maxRadiusKm: 12, arrivalBufferMinutes: 2,
        maxOrdersPerTrip: min(3, $maxOrders), maxBatchDetourMinutes: $detour, alertAfterMinutes: 5, radiusStepKm: 2,
        reassignOfflineSeconds: 90, reassignStalledMinutes: 4, payBase: 500, payPerKm: 150,
        payPerExtraOrder: 300, payPeakBonus: 400, peakHours: '12-14,19-23',
    );
    $this->order = fn (float $lat, float $lng, int $readyInMinutes = 0, int $branchId = 1) => (new Order)->forceFill([
        'branch_id' => $branchId, 'delivery_lat' => $lat, 'delivery_lng' => $lng,
        'ready_at' => $this->now->addMinutes($readyInMinutes),
    ]);
    $this->trip = fn (TripStatus $status = TripStatus::Pending, ?CarbonImmutable $atBranch = null) => (new Trip)->forceFill([
        'branch_id' => 1, 'status' => $status, 'arrived_branch_at' => $atBranch,
    ]);
});

it('joins two orders going the same way, ready together', function () {
    $first = ($this->order)(24.7150, 46.7000);
    $second = ($this->order)(24.7250, 46.7010, 3);

    expect($this->batcher->canJoin(($this->trip)(), [$first], $second, $this->branch, ($this->settings)()))->toBeTrue();
});

it('keeps orders ready more than 5 minutes apart separate', function () {
    $first = ($this->order)(24.7150, 46.7000);

    expect($this->batcher->canJoin(($this->trip)(), [$first], ($this->order)(24.7250, 46.7000, 5), $this->branch, ($this->settings)()))->toBeTrue()
        ->and($this->batcher->canJoin(($this->trip)(), [$first], ($this->order)(24.7250, 46.7000, 6), $this->branch, ($this->settings)()))->toBeFalse();
});

it('only batches drop-offs within 25° of each other as seen from the branch', function () {
    $north = ($this->order)(24.7200, 46.7000);
    // ~20° east of north.
    $nne = ($this->order)(24.7200, 46.7000 + 0.02 * tan(deg2rad(20)) / cos(deg2rad(24.7)));
    // ~30° east of north.
    $ne = ($this->order)(24.7200, 46.7000 + 0.02 * tan(deg2rad(30)) / cos(deg2rad(24.7)));

    expect($this->batcher->compatible([$north], $nne, $this->branch, ($this->settings)(3, 20)))->toBeTrue()
        ->and($this->batcher->compatible([$north], $ne, $this->branch, ($this->settings)(3, 20)))->toBeFalse();
});

it('rejects a batch whose detour exceeds the limit', function () {
    $near = ($this->order)(24.7100, 46.7000);
    $far = ($this->order)(24.7700, 46.7000); // ~7.8 km on, ~24 min more by road

    expect($this->batcher->detourSeconds($this->branch, [$near, $far]))->toBeGreaterThan(8 * 60)
        ->and($this->batcher->compatible([$near], $far, $this->branch, ($this->settings)(3, 8)))->toBeFalse()
        ->and($this->batcher->compatible([$near], $far, $this->branch, ($this->settings)(3, 30)))->toBeTrue();
});

it('caps a trip at max_orders_per_trip and never above 3', function () {
    $orders = [($this->order)(24.7100, 46.7000), ($this->order)(24.7120, 46.7000)];
    $third = ($this->order)(24.7140, 46.7000);
    $fourthTrip = [...$orders, $third];

    expect($this->batcher->compatible($orders, $third, $this->branch, ($this->settings)(3)))->toBeTrue()
        ->and($this->batcher->compatible($orders, $third, $this->branch, ($this->settings)(2)))->toBeFalse()
        ->and($this->batcher->compatible($fourthTrip, ($this->order)(24.7160, 46.7000), $this->branch, ($this->settings)(5)))->toBeFalse();
});

it('needs the same branch', function () {
    $mine = ($this->order)(24.7150, 46.7000);
    $other = ($this->order)(24.7160, 46.7000, 0, 2);

    expect($this->batcher->compatible([$mine], $other, $this->branch, ($this->settings)()))->toBeFalse();
});

it('accepts pending, offering and assigned-not-at-branch trips only', function (TripStatus $status, bool $atBranch, bool $joinable) {
    $trip = ($this->trip)($status, $atBranch ? $this->now : null);

    expect($this->batcher->canJoin($trip, [($this->order)(24.7150, 46.7000)], ($this->order)(24.7160, 46.7000), $this->branch, ($this->settings)()))->toBe($joinable);
})->with([
    'pending' => [TripStatus::Pending, false, true],
    'offering' => [TripStatus::Offering, false, true],
    'assigned, driver on the way' => [TripStatus::Assigned, false, true],
    'assigned, driver at the branch' => [TripStatus::Assigned, true, false],
    'at branch' => [TripStatus::AtBranch, true, false],
    'picked up' => [TripStatus::PickedUp, true, false],
]);

it('orders stops by nearest neighbour from the branch', function () {
    $far = ($this->order)(24.7300, 46.7000);
    $near = ($this->order)(24.7100, 46.7000);
    $middle = ($this->order)(24.7200, 46.7000);

    expect($this->batcher->sequence($this->branch, [$far, $near, $middle]))->toBe([$near, $middle, $far])
        ->and($this->batcher->detourSeconds($this->branch, [$near]))->toBe(0)
        ->and($this->batcher->plannedKm($this->branch, [$far, $near]))->toEqualWithDelta(3.336 * 1.3, 0.01);
});
