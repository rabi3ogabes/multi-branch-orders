<?php

namespace App\Domain\Menu;

use App\Domain\Branches\Models\Branch;
use App\Domain\Menu\Events\MenuStockChanged;
use App\Domain\Menu\Models\BranchOption;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Domain\Seo\Thumbnails;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The restaurant app's stock screen: what the branch sells and what the
 * kitchen has run out of. Only the menu the branch serves is on it: the
 * brand's shared one, or its own (see BranchMenus).
 *
 * Sold out "until tomorrow" sets `out_of_stock_until` to the branch's next
 * day opening (it comes back on its own); "manual" sets `sold_out` with no
 * end. Saving an override bumps the menu cache (FlushesMenuCache), so the
 * public menu and quotes see the change on the next read.
 */
final class BranchStock
{
    public const PRODUCT = 'product';

    public const OPTION = 'option';

    public const UNTIL_TOMORROW = 'tomorrow';

    public const UNTIL_MANUAL = 'manual';

    /**
     * @return array{categories: list<array<string, mixed>>}
     */
    public function board(Branch $branch, string $locale, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        /** @var Collection<int, BranchProduct> $productOverrides */
        $productOverrides = BranchProduct::withoutGlobalScopes()->where('branch_id', $branch->id)->get()->keyBy('product_id');
        /** @var Collection<int, BranchOption> $optionOverrides */
        $optionOverrides = BranchOption::withoutGlobalScopes()->where('branch_id', $branch->id)->get()->keyBy('option_id');

        $categories = Category::withoutGlobalScopes()
            ->where('brand_id', $branch->brand_id)
            ->where('branch_id', BranchMenus::menuOwner($branch))
            ->where('is_active', true)
            ->orderBy('sort')->orderBy('id')
            ->with(['products' => fn ($q) => $q->withoutGlobalScopes()->where('is_active', true)->orderBy('sort')->orderBy('id')
                ->with(['optionGroups.options' => fn ($q) => $q->where('is_active', true)])])
            ->get();

        $payload = [];
        foreach ($categories as $category) {
            $products = $category->products
                // HQ decides what a branch sells; the kitchen only marks stock.
                ->reject(fn (Product $p) => $productOverrides->get($p->id)?->is_available === false)
                ->map(fn (Product $p) => [
                    'id' => $p->id,
                    'name' => $p->localized('name', $locale),
                    'image_url' => app(Thumbnails::class)->asset($p->image_path, Thumbnails::DISH),
                    ...$this->state($productOverrides->get($p->id), $now),
                    'option_groups' => $p->optionGroups->map(fn (OptionGroup $g) => [
                        'id' => $g->id,
                        'name' => $g->localized('name', $locale),
                        'options' => $g->options
                            ->reject(fn (Option $o) => $optionOverrides->get($o->id)?->is_available === false)
                            ->map(fn (Option $o) => [
                                'id' => $o->id,
                                'name' => $o->localized('name', $locale),
                                ...$this->state($optionOverrides->get($o->id), $now),
                            ])->values()->all(),
                    ])->values()->all(),
                ])
                ->values()
                ->all();

            if ($products !== []) {
                $payload[] = ['id' => $category->id, 'name' => $category->localized('name', $locale), 'products' => $products];
            }
        }

        return ['categories' => $payload];
    }

    /**
     * @return array{type: string, id: int, is_available: bool, out_of_stock_until: string|null}
     *
     * @throws ValidationException when the item isn't on the branch's menu
     */
    public function toggle(Branch $branch, string $type, int $id, bool $available, string $until = self::UNTIL_MANUAL, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $restockAt = ! $available && $until === self::UNTIL_TOMORROW ? $branch->hours()->nextDayOpening($now)->utc() : null;
        $attributes = [
            'sold_out' => ! $available && $restockAt === null,
            'out_of_stock_until' => $restockAt,
        ];

        $override = $type === self::PRODUCT
            ? $this->productOverride($branch, $id)
            : $this->optionOverride($branch, $id);

        $override->fill($attributes)->save();

        MenuStockChanged::dispatch($branch->id, $type, $id, $available, $restockAt);

        return ['type' => $type, 'id' => $id, ...$this->state($override, $now)];
    }

    /**
     * @return array{is_available: bool, out_of_stock_until: string|null}
     */
    private function state(BranchProduct|BranchOption|null $override, CarbonImmutable $now): array
    {
        $available = $override === null || $override->inStockAt($now);

        return [
            'is_available' => $available,
            'out_of_stock_until' => $available || $override->sold_out
                ? null
                : $override->out_of_stock_until?->toIso8601ZuluString(),
        ];
    }

    private function productOverride(Branch $branch, int $productId): BranchProduct
    {
        $product = Product::withoutGlobalScopes()->whereKey($productId)->first();
        $onMenu = $product !== null && BranchMenus::serves($branch, $product);
        $override = BranchProduct::withoutGlobalScopes()->firstOrNew(['branch_id' => $branch->id, 'product_id' => $productId]);

        if (! $onMenu || ($override->exists && ! $override->is_available)) {
            throw ValidationException::withMessages(['id' => __('restaurant.errors.not_on_menu')]);
        }

        return $override;
    }

    private function optionOverride(Branch $branch, int $optionId): BranchOption
    {
        $onMenu = Option::query()->whereKey($optionId)
            ->whereHas('group.product', fn ($q) => $q->withoutGlobalScopes()
                ->where('brand_id', $branch->brand_id)
                ->where('branch_id', BranchMenus::menuOwner($branch)))
            ->exists();
        $override = BranchOption::withoutGlobalScopes()->firstOrNew(['branch_id' => $branch->id, 'option_id' => $optionId]);

        if (! $onMenu || ($override->exists && ! $override->is_available)) {
            throw ValidationException::withMessages(['id' => __('restaurant.errors.not_on_menu')]);
        }

        return $override;
    }
}
