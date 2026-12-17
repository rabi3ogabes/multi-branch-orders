<?php

use App\Domain\Marketing\Campaigns\MarketingNotification;
use App\Domain\Marketing\Segments\Rfm;
use App\Domain\Marketing\Segments\Segment;

it('scores quintiles, sharing a score among ties', function () {
    expect(Rfm::quintiles([10 => 1, 11 => 2, 12 => 3, 13 => 4, 14 => 5]))->toBe([10 => 1, 11 => 2, 12 => 3, 13 => 4, 14 => 5])
        ->and(Rfm::quintiles([10 => 1, 11 => 2, 12 => 3, 13 => 4, 14 => 5], higherIsBetter: false))->toBe([10 => 5, 11 => 4, 12 => 3, 13 => 2, 14 => 1])
        ->and(Rfm::quintiles([1 => 7, 2 => 7, 3 => 7]))->toBe([1 => 1, 2 => 1, 3 => 1])
        ->and(Rfm::quintiles([1 => 0, 2 => 0, 3 => 9]))->toBe([1 => 1, 2 => 1, 3 => 4])
        ->and(Rfm::quintiles([7 => 100]))->toBe([7 => 1])
        ->and(Rfm::quintiles([]))->toBe([]);

    $ten = Rfm::quintiles(array_combine(range(1, 10), range(1, 10)));
    expect(array_count_values($ten))->toBe([1 => 2, 2 => 2, 3 => 2, 4 => 2, 5 => 2]);
});

it('picks the segment: new, lost, at risk, vip, else active', function () {
    $rules = ['new_days' => 30, 'at_risk_days' => 30, 'lost_days' => 60, 'vip_min_score' => 4];

    expect(Rfm::segment(1, 10, 10, 5, 1, 1, $rules))->toBe(Segment::New)
        ->and(Rfm::segment(1, 40, 40, 2, 1, 1, $rules))->toBe(Segment::AtRisk)
        ->and(Rfm::segment(5, 200, 61, 1, 2, 5, $rules))->toBe(Segment::Lost)
        ->and(Rfm::segment(5, 200, 31, 2, 5, 5, $rules))->toBe(Segment::AtRisk)
        ->and(Rfm::segment(9, 200, 3, 5, 4, 4, $rules))->toBe(Segment::Vip)
        ->and(Rfm::segment(9, 200, 3, 5, 4, 3, $rules))->toBe(Segment::Active);
});

it('adds the tracking token to any link', function () {
    expect(MarketingNotification::trackedLink(null, 'T'))->toBe('/?mc=T')
        ->and(MarketingNotification::trackedLink('/b/burger', 'T'))->toBe('/b/burger?mc=T')
        ->and(MarketingNotification::trackedLink('/b/burger?x=1', 'T'))->toBe('/b/burger?x=1&mc=T')
        ->and(MarketingNotification::trackedLink('/b/burger#menu', 'T'))->toBe('/b/burger?mc=T#menu')
        ->and(MarketingNotification::trackedLink('https://example.test/p?a=b#c', 'T'))->toBe('https://example.test/p?a=b&mc=T#c');
});
