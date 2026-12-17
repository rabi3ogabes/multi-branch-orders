<?php

namespace App\Domain\Orders;

use App\Domain\Customers\Models\Customer;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\Rating;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customers rate a delivered order once, within a week: the food, and the
 * delivery when a driver brought it. A delivery rating updates the driver's
 * score (the average of their last 100).
 */
final class Ratings
{
    public const WINDOW_DAYS = 7;

    public const DRIVER_SAMPLE = 100;

    /**
     * May this order still be rated (by its customer)?
     */
    public static function canRate(Order $order, ?CarbonImmutable $now = null, ?bool $rated = null): bool
    {
        $now ??= CarbonImmutable::now();
        $rated ??= $order->relationLoaded('rating') ? $order->rating !== null : $order->rating()->exists();

        return ! $rated
            && $order->status === OrderStatus::Delivered
            && $order->delivered_at !== null
            && $order->delivered_at->addDays(self::WINDOW_DAYS)->greaterThan($now);
    }

    /** A delivery a driver brought gets delivery stars; anything else must not. */
    public static function wantsDeliveryStars(Order $order): bool
    {
        return $order->isDelivery() && $order->driver_id !== null;
    }

    /**
     * @param  list<string>  $tags
     *
     * @throws ValidationException|HttpResponseException 422 too early/late or bad stars, 409 already rated
     */
    public function rate(Order $order, Customer $customer, int $foodStars, ?int $deliveryStars, array $tags = [], ?string $comment = null, ?CarbonImmutable $now = null): Rating
    {
        $now ??= CarbonImmutable::now();

        if ($order->rating()->exists()) {
            throw self::conflict();
        }
        if ($order->status !== OrderStatus::Delivered || $order->delivered_at === null) {
            throw ValidationException::withMessages(['rating' => __('customer.rating.not_delivered')]);
        }
        if (! self::canRate($order, $now, false)) {
            throw ValidationException::withMessages(['rating' => __('customer.rating.too_late', ['days' => self::WINDOW_DAYS])]);
        }

        if (self::wantsDeliveryStars($order) && $deliveryStars === null) {
            throw ValidationException::withMessages(['delivery_stars' => __('customer.rating.delivery_required')]);
        }
        if (! self::wantsDeliveryStars($order) && $deliveryStars !== null) {
            throw ValidationException::withMessages(['delivery_stars' => __('customer.rating.delivery_not_allowed')]);
        }

        $driver = $order->driver_id === null ? null : Driver::withoutGlobalScopes()->where('user_id', $order->driver_id)->first();
        $comment = trim((string) $comment);
        $tags = array_values(array_unique($tags));

        try {
            $rating = DB::transaction(function () use ($order, $customer, $driver, $foodStars, $deliveryStars, $comment, $tags) {
                $rating = Rating::query()->create([
                    'order_id' => $order->id,
                    'customer_id' => $customer->id,
                    'company_id' => $order->company_id,
                    'branch_id' => $order->branch_id,
                    'driver_id' => $driver?->id,
                    'food_stars' => $foodStars,
                    'delivery_stars' => $deliveryStars,
                    'tags' => $tags === [] ? null : $tags,
                    'comment' => $comment === '' ? null : $comment,
                ]);

                if ($driver !== null && $deliveryStars !== null) {
                    $this->recomputeDriver($driver);
                }

                return $rating;
            });
        } catch (UniqueConstraintViolationException) {
            throw self::conflict();
        }

        return $rating->refresh();
    }

    /** drivers.rating = average of the driver's last 100 delivery stars, 2 decimals. */
    public function recomputeDriver(Driver $driver): float
    {
        $stars = Rating::query()
            ->where('driver_id', $driver->id)
            ->whereNotNull('delivery_stars')
            ->orderByDesc('id')
            ->limit(self::DRIVER_SAMPLE)
            ->pluck('delivery_stars')
            ->map(fn ($s) => (int) $s);

        if ($stars->isEmpty()) {
            return $driver->rating;
        }

        $average = round($stars->sum() / $stars->count(), 2);
        $driver->forceFill(['rating' => $average])->save();

        return $average;
    }

    private static function conflict(): HttpResponseException
    {
        $message = __('customer.rating.already_rated');

        return new HttpResponseException(response()->json([
            'message' => $message,
            'errors' => ['rating' => [$message]],
        ], 409));
    }
}
