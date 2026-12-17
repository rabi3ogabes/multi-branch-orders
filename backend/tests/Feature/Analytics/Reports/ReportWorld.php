<?php

namespace Tests\Feature\Analytics\Reports;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\Rating;
use Carbon\CarbonImmutable;
use Tests\Support\OrderKit;

/**
 * A seeded week for report tests: Monday 7 – Sunday 13 December 2026.
 *
 * Brands: burger-house (north and south) and pizza-palace (east). North and
 * east are in Riyadh (UTC+3); south runs on UTC, so the same UTC instant
 * falls on different local days and hours. Orders straddle the range's
 * edges on purpose (N5, N7 just outside; N2, N6, S1 just inside).
 */
final class ReportWorld
{
    public const FROM = '2026-12-07';

    public const TO = '2026-12-13';

    public OrderKit $kit;

    public Brand $pizza;

    public Branch $east;

    public Product $pizzaProduct;

    public Driver $driver;

    /** @var array<string, Order> */
    public array $orders = [];

    public static function build(): self
    {
        $w = new self;
        $w->kit = $kit = OrderKit::build();
        $kit->south->forceFill(['timezone' => 'UTC'])->save();
        $kit->south->refresh();

        $w->pizza = Brand::factory()->for($kit->company)->create(['slug' => 'pizza-palace', 'name_en' => 'Pizza Palace']);
        $w->east = Branch::factory()->for($w->pizza)->at(24.7000, 46.7500, 6)->create(['slug' => 'east', 'name_en' => 'East'])->refresh();
        $category = Category::factory()->for($w->pizza)->create(['name_en' => 'Pizzas']);
        $w->pizzaProduct = Product::factory()->create(['category_id' => $category->id, 'name_en' => 'Margherita', 'base_price' => 3500]);
        $w->driver = $kit->driver();
        $driverUser = $w->driver->user_id;
        $other = Customer::for($kit->otherCustomer)->id;

        $at = fn (string $utc) => CarbonImmutable::parse($utc, 'UTC');
        $o = fn (Branch $branch, array $attributes) => $kit->order($branch, ['brand_id' => $branch->brand_id, ...$attributes]);

        // North, Riyadh: a delivered delivery order with the full timeline.
        $w->orders['N1'] = $o($kit->north, [
            'channel' => 'app', 'type' => 'delivery', 'subtotal' => 4500, 'delivery_fee' => 500, 'total' => 5000,
            'created_at' => $at('2026-12-07 09:00:00'), 'pending_since' => $at('2026-12-07 09:00:00'),
            'accepted_at' => $at('2026-12-07 09:00:30'), 'ready_actual_at' => $at('2026-12-07 09:12:30'),
            'predicted_prep_min' => 10, 'actual_prep_min' => 12,
            'promised_at' => $at('2026-12-07 09:40:00'), 'delivered_at' => $at('2026-12-07 09:35:00'),
            'driver_id' => $driverUser, 'cash_collected' => 5000,
        ]);
        $w->items($w->orders['N1'], [[$kit->burger, 1, 3000], [$kit->fries, 1, 1500]]);
        $trip1 = $w->trip($kit->north, '2026-12-07 09:05:00', '2026-12-07 09:10:00', '2026-12-07 09:14:00', '2026-12-07 09:35:00');
        $w->orders['N1']->forceFill(['trip_id' => $trip1->id])->save();
        $w->event($w->orders['N1'], 'accepted', 'system');
        Rating::query()->create([
            'order_id' => $w->orders['N1']->id, 'customer_id' => $w->orders['N1']->customer_id, 'company_id' => $kit->company->id,
            'branch_id' => $kit->north->id, 'driver_id' => $w->driver->id, 'food_stars' => 5, 'delivery_stars' => 4,
        ]);

        // Placed 21:30 UTC on the 10th = 00:30 on the 11th in Riyadh: hour 0, a Friday.
        $w->orders['N2'] = $o($kit->north, [
            'channel' => 'web', 'type' => 'pickup', 'subtotal' => 6200, 'total' => 6200,
            'created_at' => $at('2026-12-10 21:30:00'), 'accepted_at' => $at('2026-12-10 21:31:00'),
            'predicted_prep_min' => 12, 'actual_prep_min' => 11, 'delivered_at' => $at('2026-12-10 21:50:00'),
        ]);
        $w->items($w->orders['N2'], [[$kit->burger, 2, 6200]]);
        $w->event($w->orders['N2'], 'accepted', 'staff');

        $w->orders['N3'] = $o($kit->north, [
            'status' => 'cancelled_by_branch', 'cancel_reason' => 'out_of_stock', 'subtotal' => 3000, 'total' => 3000,
            'created_at' => $at('2026-12-08 10:00:00'), 'cancelled_at' => $at('2026-12-08 10:05:00'),
        ]);
        $w->items($w->orders['N3'], [[$kit->burger, 1, 3000]]);
        $w->event($w->orders['N3'], 'cancelled_by_branch', 'staff');

        $w->orders['N4'] = $o($kit->north, [
            'status' => 'cancelled_by_branch', 'cancel_reason' => 'not_accepted', 'subtotal' => 2000, 'total' => 2000,
            'created_at' => $at('2026-12-09 11:00:00'), 'cancelled_at' => $at('2026-12-09 11:05:00'),
        ]);
        $w->event($w->orders['N4'], 'cancelled_by_branch', 'system');

        // 23:59 on the 6th in Riyadh: the day before the range.
        $w->orders['N5'] = $o($kit->north, ['total' => 9900, 'subtotal' => 9900, 'created_at' => $at('2026-12-06 20:59:00')]);

        // 23:59 on the 13th in Riyadh: the range's last minute. Late delivery.
        $w->orders['N6'] = $o($kit->north, [
            'channel' => 'app', 'type' => 'delivery', 'subtotal' => 5000, 'total' => 5000,
            'created_at' => $at('2026-12-13 20:59:00'), 'pending_since' => $at('2026-12-13 20:59:00'),
            'accepted_at' => $at('2026-12-13 21:00:00'), 'ready_actual_at' => $at('2026-12-13 21:20:00'),
            'predicted_prep_min' => 12, 'actual_prep_min' => 20,
            'promised_at' => $at('2026-12-13 21:45:00'), 'delivered_at' => $at('2026-12-13 21:50:00'),
            'driver_id' => $driverUser,
        ]);
        $w->items($w->orders['N6'], [[$kit->fries, 2, 2400], [$kit->burger, 1, 2600]]);
        $trip2 = $w->trip($kit->north, '2026-12-13 21:15:00', '2026-12-13 21:25:00', '2026-12-13 21:27:00', '2026-12-13 21:50:00');
        $w->orders['N6']->forceFill(['trip_id' => $trip2->id])->save();
        $w->event($w->orders['N6'], 'accepted', 'staff');

        // 00:00 on the 14th in Riyadh: just after the range.
        $w->orders['N7'] = $o($kit->north, ['total' => 7700, 'subtotal' => 7700, 'created_at' => $at('2026-12-13 21:00:00')]);

        // South runs on UTC: 22:30 on the 13th is still in range there (hour 22).
        $w->orders['S1'] = $o($kit->south, [
            'customer_id' => $other, 'channel' => 'app', 'type' => 'pickup', 'subtotal' => 5000, 'total' => 5000,
            'created_at' => $at('2026-12-13 22:30:00'),
        ]);
        $w->items($w->orders['S1'], [[$kit->burger, 2, 5000]]);
        $w->orders['S2'] = $o($kit->south, ['status' => 'refunded', 'subtotal' => 4000, 'total' => 4000, 'created_at' => $at('2026-12-12 12:00:00')]);

        // East, the second brand.
        $w->orders['E1'] = $o($w->east, [
            'customer_id' => $other, 'channel' => 'whatsapp', 'type' => 'delivery', 'subtotal' => 7000, 'delivery_fee' => 1000,
            'discount' => 0, 'total' => 8000, 'created_at' => $at('2026-12-09 15:00:00'),
        ]);
        $w->items($w->orders['E1'], [[$w->pizzaProduct, 2, 7000]]);
        $w->orders['E2'] = $o($w->east, [
            'status' => 'failed_delivery', 'failed_reason' => 'customer_unreachable', 'subtotal' => 2500, 'total' => 2500,
            'created_at' => $at('2026-12-11 18:00:00'),
        ]);
        $w->event($w->orders['E2'], 'failed_delivery', 'driver');

        // Offers: two accepted, one declined, one expired, one withdrawn (not counted).
        foreach ([[$trip1, 'accepted'], [$trip2, 'accepted'], [$trip2, 'declined'], [$trip1, 'expired'], [$trip1, 'withdrawn']] as [$trip, $status]) {
            $offer = DriverOffer::query()->create([
                'trip_id' => $trip->id, 'driver_id' => $w->driver->id, 'status' => $status, 'score' => 1, 'eta_to_branch_s' => 300,
                'earnings' => 1000, 'expires_at' => $trip->dispatch_at->addMinute(),
            ]);
            $offer->forceFill(['created_at' => $trip->dispatch_at])->save();
        }

        return $w;
    }

    /** @param list<array{0: Product, 1: int, 2: int}> $lines product, quantity, line total */
    public function items(Order $order, array $lines): void
    {
        foreach ($lines as [$product, $quantity, $lineTotal]) {
            OrderItem::query()->create([
                'order_id' => $order->id, 'product_id' => $product->id, 'name_en' => $product->name_en, 'name_ar' => $product->name_ar,
                'unit_price' => intdiv($lineTotal, $quantity), 'options_total' => 0, 'quantity' => $quantity, 'line_total' => $lineTotal,
                'prep_minutes' => 10,
            ]);
        }
    }

    public function trip(Branch $branch, string $dispatch, string $arrived, string $pickedUp, string $completed): Trip
    {
        return Trip::query()->create([
            'company_id' => $branch->company_id, 'branch_id' => $branch->id, 'driver_id' => $this->driver->id, 'status' => 'completed',
            'dispatch_at' => CarbonImmutable::parse($dispatch, 'UTC'), 'search_radius_km' => 3,
            'assigned_at' => CarbonImmutable::parse($dispatch, 'UTC'), 'arrived_branch_at' => CarbonImmutable::parse($arrived, 'UTC'),
            'picked_up_at' => CarbonImmutable::parse($pickedUp, 'UTC'), 'completed_at' => CarbonImmutable::parse($completed, 'UTC'),
        ]);
    }

    public function event(Order $order, string $to, string $actor): void
    {
        OrderEvent::query()->create([
            'order_id' => $order->id, 'from_status' => 'pending_acceptance', 'to_status' => $to,
            'actor_type' => $actor, 'created_at' => $order->created_at->addMinute(),
        ]);
    }

    /**
     * The orders in range by plain reading: placed on a local date in the
     * range in their own branch's timezone. Independent of OrderSource.
     *
     * @return list<Order>
     */
    public function inRange(): array
    {
        return array_values(Order::withoutGlobalScopes()->with('branch')->get()->filter(function (Order $order) {
            $day = $order->created_at->setTimezone($order->branch->timezone)->toDateString();

            return $day >= self::FROM && $day <= self::TO;
        })->all());
    }
}
