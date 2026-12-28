<?php

namespace App\Domain\Dispatch\Presenters;

use App\Domain\Dispatch\Geo;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The Offer resource (D4, `offer.new`, push). Stops show the zone only:
 * no address, customer name or phone until the offer is accepted.
 */
final class OfferPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function present(DriverOffer $offer): array
    {
        $offer->loadMissing(['trip.branch.brand', 'trip.branch.company']);
        $trip = $offer->trip;
        $orders = TripPresenter::orders($trip);

        $toBranchKm = $offer->eta_to_branch_s / 3600 * Geo::speedKmh();
        $route = (float) ($trip->distance_km ?? 0);
        $cash = array_sum(array_map(
            fn (Order $o) => $o->payment_method === PaymentMethod::Cash ? $o->total : 0,
            $orders,
        ));

        return [
            'id' => $offer->id,
            'trip_id' => $trip->id,
            'expires_at' => $offer->expires_at->toIso8601ZuluString(),
            'expires_in_s' => self::secondsLeft($offer->expires_at),
            'timeout_s' => max(0, (int) $offer->created_at->diffInSeconds($offer->expires_at)),
            'earnings' => $offer->earnings,
            'currency' => $trip->branch->company->currency,
            'eta_to_branch_min' => (int) ceil($offer->eta_to_branch_s / 60),
            'pickup_to_drop_km' => round($route, 1),
            'total_km' => round($toBranchKm + $route, 1),
            'orders_count' => count($orders),
            'cash_to_collect' => $cash,
            'branch' => TripPresenter::branch($trip->branch, withPhone: false),
            'stops' => array_map(fn (Order $o) => [
                'sequence' => $o->trip_sequence,
                'lat' => $o->delivery_lat,
                'lng' => $o->delivery_lng,
                'area' => self::zone($o->delivery_address ?? []),
            ], $orders),
        ];
    }

    /**
     * Seconds until the offer closes, from now. The phone counts down from
     * the moment it hears of the offer, so a wrong clock on it doesn't matter.
     */
    public static function secondsLeft(DateTimeInterface $expiresAt): float
    {
        return max(0.0, round(CarbonImmutable::now()->diffInMilliseconds($expiresAt) / 1000, 1));
    }

    /**
     * The zone ("66"), or the area an older order named.
     *
     * @param  array<string, mixed>  $address
     */
    private static function zone(array $address): ?string
    {
        foreach (['zone', 'area'] as $key) {
            $value = $address[$key] ?? null;
            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return null;
    }
}
