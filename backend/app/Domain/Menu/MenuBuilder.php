<?php

namespace App\Domain\Menu;

use App\Domain\Branches\Models\Branch;
use App\Domain\Menu\Builder\BuilderScene;
use App\Domain\Menu\Builder\LayerArt;
use App\Domain\Menu\Builder\OrderStyle;
use App\Domain\Menu\Models\BranchOption;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Domain\Menu\Support\MenuCache;
use App\Domain\Seo\Thumbnails;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Collection;

/**
 * A branch's menu: the brand's shared menu with the branch's overrides
 * merged in, or the branch's own menu.
 *
 * - Products a branch switched off are left out.
 * - Products or options the kitchen marked sold out are shown as sold out;
 *   with an end time (`available_again_at`) they come back on their own:
 *   the cache entry never outlives the earliest restock.
 * - Cached per brand version, branch and locale; any menu edit bumps the
 *   brand version (see FlushesMenuCache).
 */
final class MenuBuilder
{
    private const MAX_TTL_SECONDS = 3600;

    public function __construct(
        private readonly Cache $cache,
        private readonly MenuCache $keys,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forBranch(Branch $branch, string $locale, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $key = $this->keys->key($branch->brand_id, $branch->id, $locale);

        /** @var array{menu: array<string, mixed>, expires_at: int}|null $hit */
        $hit = $this->cache->get($key);
        if (is_array($hit) && $hit['expires_at'] > $now->getTimestamp()) {
            return $hit['menu'];
        }

        [$menu, $restockAt] = $this->build($branch, $locale, $now);

        $expiresAt = $now->addSeconds(self::MAX_TTL_SECONDS);
        if ($restockAt !== null && $restockAt->lessThan($expiresAt)) {
            $expiresAt = $restockAt;
        }
        $this->cache->put($key, ['menu' => $menu, 'expires_at' => $expiresAt->getTimestamp()], $expiresAt);

        return $menu;
    }

    /**
     * @return array{0: array<string, mixed>, 1: CarbonImmutable|null}
     */
    private function build(Branch $branch, string $locale, CarbonImmutable $now): array
    {
        /** @var Collection<int, BranchProduct> $productOverrides */
        $productOverrides = BranchProduct::withoutGlobalScopes()->where('branch_id', $branch->id)->get()->keyBy('product_id');
        /** @var Collection<int, BranchOption> $optionOverrides */
        $optionOverrides = BranchOption::withoutGlobalScopes()->where('branch_id', $branch->id)->get()->keyBy('option_id');

        $restocks = collect([...$productOverrides->all(), ...$optionOverrides->all()])
            ->map(fn (BranchProduct|BranchOption $o) => $o->is_available ? $o->out_of_stock_until : null)
            ->filter(fn (?CarbonImmutable $at) => $at !== null && $at->greaterThan($now))
            ->sort()
            ->values();

        // The brand's shared menu, or the branch's own.
        $owner = BranchMenus::menuOwner($branch);
        $categories = Category::withoutGlobalScopes()
            ->where('brand_id', $branch->brand_id)
            ->where('branch_id', $owner)
            ->where('is_active', true)
            ->orderBy('sort')->orderBy('id')
            ->with(['products' => fn ($q) => $q->withoutGlobalScopes()->where('is_active', true)->orderBy('sort')->orderBy('id')
                ->with(['optionGroups.options' => fn ($q) => $q->where('is_active', true)])])
            ->get();

        $payload = $categories
            ->map(function (Category $category) use ($productOverrides, $optionOverrides, $locale, $now) {
                $products = $category->products
                    ->reject(fn (Product $p) => $productOverrides->get($p->id)?->is_available === false)
                    ->map(fn (Product $p) => $this->product($p, $productOverrides->get($p->id), $optionOverrides, $locale, $now))
                    ->values();

                return [
                    'id' => $category->id,
                    'name' => $category->localized('name', $locale),
                    'products' => $products->all(),
                ];
            })
            ->filter(fn (array $category) => $category['products'] !== [])
            ->values()
            ->all();

        $menu = [
            'branch_id' => $branch->id,
            'brand_id' => $branch->brand_id,
            'locale' => $locale,
            'currency' => (string) config('platform.currency'),
            'version' => $this->keys->version($branch->brand_id),
            'generated_at' => $now->toIso8601ZuluString(),
            'categories' => $payload,
        ];

        return [$menu, $restocks->first()];
    }

    /**
     * @param  Collection<int, BranchOption>  $optionOverrides
     * @return array<string, mixed>
     */
    private function product(Product $product, ?BranchProduct $override, Collection $optionOverrides, string $locale, CarbonImmutable $now): array
    {
        $soldOutUntil = $override?->out_of_stock_until?->greaterThan($now) ? $override->out_of_stock_until : null;
        $inStock = $override === null || $override->inStockAt($now);

        return [
            'id' => $product->id,
            'name' => $product->localized('name', $locale),
            'description' => $product->localized('description', $locale) ?: null,
            'image_url' => app(Thumbnails::class)->asset($product->image_path, Thumbnails::DISH),
            'price' => $override->price_override ?? $product->base_price,
            'base_price' => $product->base_price,
            'prep_minutes' => $product->prep_minutes,
            'calories' => $product->calories,
            'is_featured' => $product->is_featured,
            // Order types it is offered for; null: all of them.
            'channels' => $product->channels === null || $product->channels === [] ? null : $product->channels,
            'is_available' => $inStock,
            'available_again_at' => $override?->sold_out ? null : $soldOutUntil?->toIso8601ZuluString(),
            // standard: a list of choices; builder: the dish is built on screen.
            'order_style' => $product->order_style->value,
            'builder' => $product->order_style === OrderStyle::Builder
                ? ['scene' => ($product->builder_scene ?? BuilderScene::Board)->value]
                : null,
            'option_groups' => $product->optionGroups
                ->map(fn (OptionGroup $group) => [
                    'id' => $group->id,
                    'name' => $group->localized('name', $locale),
                    'min' => $group->min_select,
                    'max' => $group->max_select,
                    'required' => $group->isRequired(),
                    'options' => $group->options
                        ->reject(fn (Option $o) => $optionOverrides->get($o->id)?->is_available === false)
                        ->map(function (Option $option) use ($optionOverrides, $locale, $now) {
                            $override = $optionOverrides->get($option->id);

                            return [
                                'id' => $option->id,
                                'name' => $option->localized('name', $locale),
                                'price_delta' => $option->price_delta,
                                'is_default' => $option->is_default,
                                'is_available' => $override === null || $override->inStockAt($now),
                                // What it adds to a built dish, and a stack's top half.
                                'layer' => self::layer($option->layer_path, $option->layer_aspect),
                                'layer_top' => self::layer($option->layer_top_path, $option->layer_top_aspect),
                            ];
                        })
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
        ];
    }

    /** @return array{url: string, aspect: float}|null */
    private static function layer(?string $path, ?float $aspect): ?array
    {
        $url = LayerArt::url($path);

        return $url === null ? null : ['url' => $url, 'aspect' => $aspect ?? 1.0];
    }
}
