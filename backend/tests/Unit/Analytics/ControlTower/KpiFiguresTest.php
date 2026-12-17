<?php

use App\Domain\Analytics\ControlTower\KpiFigures;

it('derives averages and percentages from its counters', function () {
    $f = new KpiFigures(accepted: 3, acceptSeconds: 271, delivered: 3, onTime: 2);

    expect($f->avgAcceptSeconds())->toBe(90)
        ->and($f->onTimePercent())->toBe(66.7)
        ->and((new KpiFigures)->avgAcceptSeconds())->toBeNull()
        ->and((new KpiFigures)->onTimePercent())->toBeNull();
});

it('adds up exactly, so brand and company figures reconcile with their branches', function () {
    $a = new KpiFigures(active: 2, late: 1, unaccepted: 1, driversBusy: 1, accepted: 2, acceptSeconds: 100, delivered: 4, onTime: 3, ordersToday: 5, revenue: 12000);
    $b = new KpiFigures(active: 1, unaccepted: 1, accepted: 1, acceptSeconds: 20, delivered: 1, onTime: 1, ordersToday: 1, revenue: 500);

    $sum = $a->plus($b);

    expect([$sum->active, $sum->late, $sum->unaccepted, $sum->driversBusy, $sum->ordersToday, $sum->revenue])->toBe([3, 1, 2, 1, 6, 12500])
        ->and($sum->avgAcceptSeconds())->toBe(40)
        ->and($sum->onTimePercent())->toBe(80.0)
        ->and($sum->driversOnline)->toBeNull()
        ->and($sum->withDrivers(7, 3)->driversOnline)->toBe(7)
        ->and($sum->withDrivers(7, 3)->revenue)->toBe(12500);
});
