<?php

use App\Domain\Dispatch\CandidateScorer;
use App\Domain\Dispatch\Geo;
use App\Domain\Drivers\Models\Driver;
use Carbon\CarbonImmutable;

beforeEach(function () {
    config([
        'platform.dispatch.weights' => ['a' => 1, 'b' => 4, 'c' => 3, 'd' => 5, 'e' => 3],
        'platform.dispatch.road_factor' => 1.3,
        'platform.dispatch.speed_kmh' => 25,
    ]);
    $this->now = CarbonImmutable::parse('2026-12-18T12:00:00Z');
    $this->scorer = new CandidateScorer;
    $this->driver = fn (array $attrs = []) => (new Driver)->forceFill(['rating' => 5.0, 'last_heading' => null, 'last_order_at' => null, ...$attrs]);
});

it('scores a·eta + b·load + c/(idle+1) + d·(1 − rating/5) − e·direction', function () {
    $driver = ($this->driver)(['rating' => 4.0, 'last_heading' => 10, 'last_order_at' => $this->now->subMinutes(9)]);

    $candidate = $this->scorer->score($driver, 2.0, 1, 0.0, $this->now);

    $etaMin = Geo::etaSeconds(2.0) / 60;
    $expected = 1 * $etaMin + 4 * 1 + 3 / (9 + 1) + 5 * (1 - 4 / 5) - 3 * 1;
    expect($candidate->score)->toEqualWithDelta($expected, 0.001)
        ->and($candidate->etaSeconds)->toBe(Geo::etaSeconds(2.0))
        ->and($candidate->sameDirection)->toBeTrue()
        ->and($candidate->activeOrders)->toBe(1);
});

it('prefers the nearer driver, all else equal', function () {
    $near = $this->scorer->score(($this->driver)(), 1.0, 0, null, $this->now);
    $far = $this->scorer->score(($this->driver)(), 4.0, 0, null, $this->now);

    expect($near->score)->toBeLessThan($far->score);
});

it('favours a driver who has waited longer (fairness)', function () {
    $justDelivered = $this->scorer->score(($this->driver)(['last_order_at' => $this->now]), 1.0, 0, null, $this->now);
    $waiting = $this->scorer->score(($this->driver)(['last_order_at' => $this->now->subMinutes(30)]), 1.0, 0, null, $this->now);

    expect($waiting->score)->toBeLessThan($justDelivered->score)
        ->and($justDelivered->score - $waiting->score)->toEqualWithDelta(3 - 3 / 31, 0.001);
});

it('penalises a lower rating and extra active orders', function () {
    $top = $this->scorer->score(($this->driver)(['rating' => 5.0]), 1.0, 0, null, $this->now);
    $low = $this->scorer->score(($this->driver)(['rating' => 3.0]), 1.0, 0, null, $this->now);
    $busy = $this->scorer->score(($this->driver)(['rating' => 5.0]), 1.0, 2, null, $this->now);

    expect($low->score - $top->score)->toEqualWithDelta(2.0, 0.001)
        ->and($busy->score - $top->score)->toEqualWithDelta(8.0, 0.001);
});

it('gives the direction bonus within 45° of the trip bearing only', function (int $heading, bool $bonus) {
    $candidate = $this->scorer->score(($this->driver)(['last_heading' => $heading]), 1.0, 0, 90.0, $this->now);

    expect($candidate->sameDirection)->toBe($bonus);
})->with([
    'same way' => [90, true],
    '45° off' => [135, true],
    '46° off' => [136, false],
    'opposite' => [270, false],
]);

it('reads weights from config', function () {
    config(['platform.dispatch.weights' => ['a' => 0, 'b' => 0, 'c' => 0, 'd' => 0, 'e' => 10]]);

    $candidate = $this->scorer->score(($this->driver)(['last_heading' => 0]), 3.0, 4, 0.0, $this->now);

    expect($candidate->score)->toBe(-10.0);
});
