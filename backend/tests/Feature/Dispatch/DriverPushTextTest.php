<?php

use App\Domain\Dispatch\Enums\WithdrawReason;
use App\Domain\Dispatch\Events\TripUpdated;
use App\Domain\Notifications\DriverPush;

function driverPushText(string $type, string $locale, ?string $reason = null, int $count = 1): string
{
    $data = app(DriverPush::class)
        ->message($type, $reason === null ? [] : ['reason' => $reason], ['amount' => 'QAR 10.00', 'branch' => 'West Bay', 'count' => $count], $locale)
        ->data;

    return $data['title'].' | '.$data['body'];
}

it('says how many orders an offer has, in one form', function (string $locale, int $count, string $text) {
    expect(driverPushText(DriverPush::OFFER, $locale, count: $count))->toBe($text);
})->with([
    ['en', 1, 'New delivery · QAR 10.00 | West Bay · 1 order'],
    ['en', 3, 'New delivery · QAR 10.00 | West Bay · 3 orders'],
    ['ar', 1, 'توصيلة جديدة · QAR 10.00 | West Bay · طلب واحد'],
    ['ar', 2, 'توصيلة جديدة · QAR 10.00 | West Bay · طلبان'],
    ['ar', 3, 'توصيلة جديدة · QAR 10.00 | West Bay · 3 طلبات'],
    ['ar', 11, 'توصيلة جديدة · QAR 10.00 | West Bay · 11 طلبًا'],
]);

it('tells the driver what happened to the trip', function () {
    expect(driverPushText(DriverPush::TRIP_UPDATED, 'en', TripUpdated::ASSIGNED))->toStartWith('New trip for you')
        ->and(driverPushText(DriverPush::TRIP_UPDATED, 'en', TripUpdated::ORDER_READY))->toStartWith('The food is ready')
        ->and(driverPushText(DriverPush::TRIP_UPDATED, 'en', TripUpdated::ORDER_ADDED))->toStartWith('An order was added')
        ->and(driverPushText(DriverPush::TRIP_UPDATED, 'en', TripUpdated::ORDER_REMOVED))->toStartWith('An order was taken off')
        ->and(driverPushText(DriverPush::TRIP_WITHDRAWN, 'en', WithdrawReason::Cancelled->value))->toStartWith('Trip cancelled')
        ->and(driverPushText(DriverPush::TRIP_WITHDRAWN, 'en', WithdrawReason::Manual->value))->toStartWith('Trip reassigned')
        ->and(driverPushText(DriverPush::TRIP_UPDATED, 'en', 'something new'))->toStartWith('Your trip changed');
});

it('has every text in both languages, without a missing key', function (string $type, ?string $reason) {
    foreach (['en', 'ar'] as $locale) {
        expect(driverPushText($type, $locale, $reason))->not->toContain('driver.push')->not->toContain('{1}');
    }
    expect(driverPushText($type, 'ar', $reason))->not->toBe(driverPushText($type, 'en', $reason));
})->with([
    [DriverPush::OFFER, null],
    [DriverPush::TRIP_UPDATED, null],
    [DriverPush::TRIP_UPDATED, TripUpdated::ASSIGNED],
    [DriverPush::TRIP_UPDATED, TripUpdated::ORDER_ADDED],
    [DriverPush::TRIP_UPDATED, TripUpdated::ORDER_REMOVED],
    [DriverPush::TRIP_UPDATED, TripUpdated::ORDER_READY],
    [DriverPush::TRIP_WITHDRAWN, WithdrawReason::Cancelled->value],
    [DriverPush::TRIP_WITHDRAWN, WithdrawReason::DriverOffline->value],
]);
