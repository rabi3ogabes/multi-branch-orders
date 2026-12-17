<?php

namespace App\Domain\Orders;

use App\Domain\Customers\Models\Address;
use App\Domain\Menu\Models\BranchOption;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderItemOption;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * "Order again": a past order rebuilt as a cart against today's menu at the
 * same branch. The app then quotes it as usual.
 *
 * - Product gone (deleted, switched off, not sold at the branch any more) or
 *   a required choice gone: the item moves to `unavailable` (`removed`).
 * - Product or a required choice sold out: `unavailable` (`sold_out`).
 * - An optional choice gone or sold out: dropped, the item is kept, and it
 *   is listed under `unavailable` too (`option_removed`).
 */
final class Reorder
{
    public const SOLD_OUT = 'sold_out';

    public const REMOVED = 'removed';

    public const OPTION_REMOVED = 'option_removed';

    /**
     * @return array{brand: array{id: int, slug: string}, branch_id: int, type: string, address_id: int|null,
     *     items: list<array{product_id: int, quantity: int, option_ids: list<int>, notes: string|null}>,
     *     unavailable: list<array{name: string, reason: string}>}
     */
    public function draft(Order $order, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $order->loadMissing(['brand', 'items.options']);

        $productIds = $order->items->pluck('product_id')->filter()->unique()->values()->all();

        /** @var Collection<int, Product> $products */
        $products = Product::withoutGlobalScopes()
            ->with(['optionGroups.options'])
            ->where('brand_id', $order->brand_id)
            ->whereIn('id', $productIds)
            ->get()->keyBy('id');

        $activeCategories = Category::withoutGlobalScopes()
            ->whereIn('id', $products->pluck('category_id')->unique()->values()->all())
            ->where('is_active', true)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        /** @var Collection<int, BranchProduct> $productOverrides */
        $productOverrides = BranchProduct::withoutGlobalScopes()
            ->where('branch_id', $order->branch_id)->whereIn('product_id', $productIds)
            ->get()->keyBy('product_id');

        /** @var Collection<int, BranchOption> $optionOverrides */
        $optionOverrides = BranchOption::withoutGlobalScopes()
            ->where('branch_id', $order->branch_id)
            ->whereIn('option_id', $order->items->flatMap(fn (OrderItem $i) => $i->options->pluck('option_id'))->filter()->unique()->values()->all())
            ->get()->keyBy('option_id');

        $items = [];
        $unavailable = [];

        foreach ($order->items as $item) {
            $name = $item->localized('name');
            $product = $item->product_id === null ? null : $products->get($item->product_id);
            $override = $product === null ? null : $productOverrides->get($product->id);

            if ($product === null || ! $product->is_active || ! in_array($product->category_id, $activeCategories, true) || $override?->is_available === false) {
                $unavailable[] = ['name' => $name, 'reason' => self::REMOVED];

                continue;
            }
            if ($override !== null && ! $override->inStockAt($now)) {
                $unavailable[] = ['name' => $name, 'reason' => self::SOLD_OUT];

                continue;
            }

            /** @var Collection<int, Option> $offered */
            $offered = $product->optionGroups
                ->flatMap(fn (OptionGroup $g) => $g->options->filter(fn (Option $o) => $o->is_active))
                ->keyBy('id');

            $kept = [];
            $dropped = false;
            $droppedSoldOut = false;
            foreach ($item->options as $chosen) {
                /** @var OrderItemOption $chosen */
                $option = $chosen->option_id === null ? null : $offered->get($chosen->option_id);
                $optionOverride = $option === null ? null : $optionOverrides->get($option->id);

                if ($option === null || $optionOverride?->is_available === false) {
                    $dropped = true;
                } elseif ($optionOverride !== null && ! $optionOverride->inStockAt($now)) {
                    $dropped = true;
                    $droppedSoldOut = true;
                } else {
                    $kept[] = $option;
                }
            }

            // Every choice group must still be satisfied by what is left.
            $broken = $product->optionGroups->contains(function (OptionGroup $group) use ($kept) {
                $count = count(array_filter($kept, fn (Option $o) => $o->option_group_id === $group->id));

                return $count < $group->min_select || ($group->max_select > 0 && $count > $group->max_select);
            });

            if ($broken) {
                $unavailable[] = ['name' => $name, 'reason' => $droppedSoldOut ? self::SOLD_OUT : self::REMOVED];

                continue;
            }

            $items[] = [
                'product_id' => $product->id,
                'quantity' => $item->quantity,
                'option_ids' => array_map(fn (Option $o) => $o->id, $kept),
                'notes' => $item->notes,
            ];

            if ($dropped) {
                $unavailable[] = ['name' => $name, 'reason' => self::OPTION_REMOVED];
            }
        }

        $addressId = $order->address_id !== null
            && Address::query()->whereKey($order->address_id)->where('customer_id', $order->customer_id)->exists()
            ? $order->address_id
            : null;

        return [
            'brand' => ['id' => $order->brand->id, 'slug' => $order->brand->slug],
            'branch_id' => $order->branch_id,
            'type' => $order->type->value,
            'address_id' => $addressId,
            'items' => $items,
            'unavailable' => $unavailable,
        ];
    }
}
