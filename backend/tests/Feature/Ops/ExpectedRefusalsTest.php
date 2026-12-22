<?php

use App\Domain\Dispatch\DispatchError;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Routing\RouteUnavailable;
use App\Domain\Orders\TransitionDenied;
use Illuminate\Support\Facades\Exceptions;

it('keeps expected refusals out of the error log and Sentry', function () {
    Exceptions::fake();

    report(DispatchError::tooFar('branch', 5000, 300));
    report(DispatchError::status(__('driver.errors.offline')));
    report(new RouteUnavailable('zone', __('orders.errors.outside_zone')));
    report(TransitionDenied::between(OrderStatus::Delivered, OrderStatus::Preparing));

    Exceptions::assertNothingReported();
});

it('still reports real faults', function () {
    Exceptions::fake();

    report(new RuntimeException('Database went away'));

    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Database went away');
});
