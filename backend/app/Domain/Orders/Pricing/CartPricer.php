<?php

namespace App\Domain\Orders\Pricing;

use App\Domain\Branches\Models\Branch;
use App\Domain\Menu\BranchMenus;
use App\Domain\Menu\Models\BranchOption;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Enums\OrderType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Checks a cart against the menu and prices it at a branch.
 *
 * resolve(): branch-independent rules (the item is on the brand menu, the
 * choices belong to it, each choice group's min/max). Breaking them is a
 * client error, reported per line.
 * priceAt(): the branch's prices and stock. An item a branch can't sell is
 * not an error, just a reason to route elsewhere.
 */
final class CartPricer
{
    /**
     * @param  list<array{product_id: int, quantity: int, option_ids?: list<int>, notes?: string|null}>  $items
     * @return list<CartLine>
     *
     * @throws ValidationException
     */
    public function resolve(int $brandId, array $items): array
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('orders.cart.empty')]);
        }

        /** @var Collection<int, Product> $products */
        $products = Product::withoutGlobalScopes()
            ->with(['optionGroups.options'])
            ->where('brand_id', $brandId)
            ->where('is_active', true)
            ->whereIn('id', array_map(fn (array $i) => (int) $i['product_id'], $items))
            ->get()
            ->keyBy('id');

        $errors = [];
        $lines = [];

        foreach ($items as $index => $item) {
            $product = $products->get((int) $item['product_id']);
            if ($product === null || ! $product->category()->withoutGlobalScopes()->where('is_active', true)->exists()) {
                $errors["items.{$index}.product_id"] = __('orders.cart.product_missing');

                continue;
            }

            $chosenIds = array_map('intval', $item['option_ids'] ?? []);
            if (count($chosenIds) !== count(array_unique($chosenIds))) {
                $errors["items.{$index}.option_ids"] = __('orders.cart.option_duplicate');

                continue;
            }

            /** @var Collection<int, Option> $offered */
            $offered = $product->optionGroups
                ->flatMap(fn (OptionGroup $g) => $g->options->filter(fn (Option $o) => $o->is_active))
                ->keyBy('id');

            $chosen = [];
            foreach ($chosenIds as $id) {
                $option = $offered->get($id);
                if ($option === null) {
                    $errors["items.{$index}.option_ids"] = __('orders.cart.option_invalid');

                    continue 2;
                }
                $chosen[] = $option;
            }

            foreach ($product->optionGroups as $group) {
                $count = count(array_filter($chosen, fn (Option $o) => $o->option_group_id === $group->id));
                if ($count < $group->min_select) {
                    $errors["items.{$index}.option_ids"] = __('orders.cart.group_min', ['min' => $group->min_select, 'group' => $group->localized('name')]);

                    continue 2;
                }
                if ($group->max_select > 0 && $count > $group->max_select) {
                    $errors["items.{$index}.option_ids"] = __('orders.cart.group_max', ['max' => $group->max_select, 'group' => $group->localized('name')]);

                    continue 2;
                }
            }

            foreach ($chosen as $option) {
                $option->setRelation('group', $product->optionGroups->firstWhere('id', $option->option_group_id));
            }

            $notes = isset($item['notes']) ? trim((string) $item['notes']) : '';
            $lines[] = new CartLine($product, (int) $item['quantity'], $chosen, $notes === '' ? null : $notes);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $lines;
    }

    /**
     * @param  list<CartLine>  $lines
     */
    public function priceAt(Branch $branch, array $lines, CarbonImmutable $now, ?OrderType $type = null): PricedCart
    {
        $productIds = array_map(fn (CartLine $l) => $l->product->id, $lines);
        $optionIds = array_merge([], ...array_map(fn (CartLine $l) => $l->optionIds(), $lines));

        /** @var Collection<int, BranchProduct> $productOverrides */
        $productOverrides = BranchProduct::withoutGlobalScopes()
            ->where('branch_id', $branch->id)->whereIn('product_id', $productIds)
            ->get()->keyBy('product_id');

        /** @var Collection<int, BranchOption> $optionOverrides */
        $optionOverrides = $optionIds === [] ? collect() : BranchOption::withoutGlobalScopes()
            ->where('branch_id', $branch->id)->whereIn('option_id', $optionIds)
            ->get()->keyBy('option_id');

        $priced = [];
        foreach ($lines as $line) {
            $override = $productOverrides->get($line->product->id);
            // A dish from another menu, or not offered for this kind of order, can't be sold here.
            $available = BranchMenus::serves($branch, $line->product)
                && BranchMenus::offersFor($line->product, $type)
                && ($override === null || $override->isSellableAt($now));

            foreach ($line->options as $option) {
                $optionOverride = $optionOverrides->get($option->id);
                $available = $available && ($optionOverride === null || $optionOverride->isSellableAt($now));
            }

            $priced[] = new PricedLine(
                line: $line,
                unitPrice: $override->price_override ?? $line->product->base_price,
                optionsTotal: array_sum(array_map(fn (Option $o) => $o->price_delta, $line->options)),
                available: $available,
            );
        }

        return new PricedCart($priced);
    }
}
