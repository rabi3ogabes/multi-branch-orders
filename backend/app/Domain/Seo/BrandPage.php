<?php

namespace App\Domain\Seo;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Support\OpeningHours;
use App\Domain\Menu\MenuBuilder;
use Carbon\CarbonImmutable;

/**
 * Everything the server-rendered brand page needs: the branch it speaks
 * for, its menu flattened for HTML, and the schema.org Restaurant graph.
 *
 * The branch is the brand's first one taking orders now, else its first
 * active one; its menu is exactly what GET /branches/{id}/menu serves.
 */
final class BrandPage
{
    private const SCHEMA_DAYS = [
        'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday',
        'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday',
    ];

    public function __construct(
        private readonly MenuBuilder $menus,
        private readonly SiteUrls $urls,
        private readonly Thumbnails $thumbs,
    ) {}

    public function branchFor(Brand $brand, ?CarbonImmutable $now = null): ?Branch
    {
        $now ??= CarbonImmutable::now();

        $branches = Branch::withoutGlobalScopes()
            ->where('brand_id', $brand->id)
            ->where('is_active', true)
            ->with(['hourExceptions' => fn ($q) => $q->where('date', '>=', $now->subDay()->toDateString())])
            ->orderBy('id')
            ->get();

        return $branches->first(fn (Branch $branch) => $branch->acceptsOrdersAt($now)) ?? $branches->first();
    }

    /**
     * @return array{
     *     name: string,
     *     tagline: string|null,
     *     logo: string|null,
     *     theme: BrandTheme,
     *     title: string,
     *     description: string,
     *     canonical: string,
     *     alternates: array<string, string>,
     *     image: string,
     *     card: 'summary'|'summary_large_image',
     *     branch: array{name: string, address: string|null, phone: string|null, hours: list<array{day: string, times: list<string>}>}|null,
     *     currency: string,
     *     categories: list<array{id: int, name: string, items: list<array{name: string, description: string|null, image: string|null, thumb: string|null, thumb_2x: string|null, price: string, available: bool}>}>,
     *     json_ld: array<string, mixed>,
     * }
     */
    public function build(Brand $brand, PageLocale $locale): array
    {
        $lang = $locale->lang;
        $path = 'b/'.$brand->slug;
        $name = $brand->localized('name', $lang);
        $tagline = $brand->localized('tagline', $lang) ?: null;
        $logo = $this->urls->storage($brand->logo_path);
        // The cover photo is what a shared link should show; the logo and
        // then the app icon stand in for a brand without one.
        $cover = $this->urls->storage($brand->cover_path);
        // A ?lang= URL names itself; the plain URL is the x-default, which
        // follows the visitor's language, so it names itself too.
        $canonical = $locale->explicit ? $this->urls->to($path, $lang) : $this->urls->to($path);

        $branch = $this->branchFor($brand);
        $menu = $branch !== null ? $this->menus->forBranch($branch, $lang) : null;
        $currency = is_string($menu['currency'] ?? null) ? $menu['currency'] : (string) config('platform.currency');
        $categories = $this->categories($menu, $currency, $lang);

        $description = $tagline !== null
            ? Copy::t('brand.description_tagline', $lang, ['brand' => $name, 'tagline' => $tagline])
            : Copy::t('brand.description', $lang, ['brand' => $name]);

        return [
            'name' => $name,
            'tagline' => $tagline,
            'logo' => $logo,
            'theme' => new BrandTheme($brand->colors),
            'title' => Copy::t('brand.title', $lang, ['brand' => $name]),
            'description' => $description,
            'canonical' => $canonical,
            'alternates' => $this->urls->alternates($path),
            'image' => $cover ?? $logo ?? $this->urls->defaultImage(),
            // A wide picture (the cover, or the platform card) earns the large
            // preview; a square logo stays small.
            'card' => $cover === null && $logo !== null ? 'summary' : 'summary_large_image',
            'branch' => $branch !== null ? [
                'name' => $branch->localized('name', $lang),
                'address' => $branch->localized('address', $lang) ?: null,
                'phone' => $branch->phone,
                'hours' => $this->hoursTable($branch, $lang),
            ] : null,
            'currency' => $currency,
            'categories' => $categories,
            'json_ld' => $this->schema($brand, $branch, $menu, $name, $tagline, $logo, $cover, $canonical, $currency, $lang),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $menu
     * @return list<array{id: int, name: string, items: list<array{name: string, description: string|null, image: string|null, thumb: string|null, thumb_2x: string|null, price: string, available: bool}>}>
     */
    private function categories(?array $menu, string $currency, string $lang): array
    {
        $out = [];
        foreach ($this->menuCategories($menu) as $category) {
            $items = [];
            foreach ($category['products'] as $product) {
                $items[] = [
                    'name' => $product['name'],
                    'description' => $product['description'],
                    'image' => $this->thumbs->originalUrl($product['image_url']),
                    // The menu draws photos at 112 px: send a small WebP
                    // rather than the full upload, the original if it can't.
                    'thumb' => $this->thumbs->forUrl($product['image_url'], 240) ?? $product['image_url'],
                    'thumb_2x' => $this->thumbs->forUrl($product['image_url'], 480),
                    'price' => Money::display($product['price'], $currency, $lang),
                    'available' => $product['is_available'],
                ];
            }
            $out[] = ['id' => $category['id'], 'name' => $category['name'], 'items' => $items];
        }

        return $out;
    }

    /**
     * The menu payload, narrowed to the fields the page reads.
     *
     * @param  array<string, mixed>|null  $menu
     * @return list<array{id: int, name: string, products: list<array{id: int, name: string, description: string|null, image_url: string|null, price: int, calories: int|null, is_available: bool}>}>
     */
    private function menuCategories(?array $menu): array
    {
        $categories = [];
        foreach (is_array($menu['categories'] ?? null) ? $menu['categories'] : [] as $category) {
            if (! is_array($category)) {
                continue;
            }
            $products = [];
            foreach (is_array($category['products'] ?? null) ? $category['products'] : [] as $p) {
                if (! is_array($p)) {
                    continue;
                }
                $products[] = [
                    'id' => (int) ($p['id'] ?? 0),
                    'name' => (string) ($p['name'] ?? ''),
                    'description' => is_string($p['description'] ?? null) && $p['description'] !== '' ? $p['description'] : null,
                    'image_url' => is_string($p['image_url'] ?? null) ? $p['image_url'] : null,
                    'price' => (int) ($p['price'] ?? 0),
                    'calories' => is_int($p['calories'] ?? null) ? $p['calories'] : null,
                    'is_available' => (bool) ($p['is_available'] ?? true),
                ];
            }
            $categories[] = [
                'id' => (int) ($category['id'] ?? 0),
                'name' => (string) ($category['name'] ?? ''),
                'products' => $products,
            ];
        }

        return $categories;
    }

    /**
     * Weekly hours as display rows, Saturday-first in Arabic (the local
     * week). An empty `times` list means closed that day.
     *
     * @return list<array{day: string, times: list<string>}>
     */
    private function hoursTable(Branch $branch, string $lang): array
    {
        $weekly = $branch->opening_hours ?? [];
        $days = $lang === 'ar'
            ? ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri']
            : OpeningHours::DAYS;

        $rows = [];
        foreach ($days as $day) {
            $intervals = $weekly[$day] ?? [];
            $times = [];
            foreach ($intervals as [$open, $close]) {
                $times[] = $open === '00:00' && in_array($close, ['24:00', '23:59', '00:00'], true)
                    ? Copy::t('hours.all_day', $lang)
                    : $open.'–'.$close;
            }
            $rows[] = ['day' => Copy::t('days.'.$day, $lang), 'times' => $times];
        }

        return $rows;
    }

    /**
     * schema.org Restaurant with its menu.
     *
     * @param  array<string, mixed>|null  $menu
     * @return array<string, mixed>
     */
    private function schema(Brand $brand, ?Branch $branch, ?array $menu, string $name, ?string $tagline, ?string $logo, ?string $cover, string $canonical, string $currency, string $lang): array
    {
        $categories = $this->menuCategories($menu);
        $prices = [];
        $sections = [];
        foreach ($categories as $category) {
            $items = [];
            foreach ($category['products'] as $product) {
                $prices[] = $product['price'];
                $item = [
                    '@type' => 'MenuItem',
                    'name' => $product['name'],
                    'description' => $product['description'],
                    'image' => $this->thumbs->originalUrl($product['image_url']),
                    'offers' => [
                        '@type' => 'Offer',
                        'price' => Money::major($product['price'], $currency),
                        'priceCurrency' => $currency,
                        'availability' => $product['is_available'] ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                    ],
                ];
                if ($product['calories'] !== null) {
                    $item['nutrition'] = ['@type' => 'NutritionInformation', 'calories' => $product['calories'].' calories'];
                }
                $items[] = array_filter($item, static fn ($v) => $v !== null);
            }
            $sections[] = ['@type' => 'MenuSection', 'name' => $category['name'], 'hasMenuItem' => $items];
        }

        $restaurant = [
            '@context' => 'https://schema.org',
            '@type' => 'Restaurant',
            '@id' => $this->urls->to('b/'.$brand->slug).'#restaurant',
            'name' => $name,
            'url' => $canonical,
            'description' => $tagline,
            'logo' => $logo,
            'image' => match (true) {
                $cover !== null && $logo !== null => [$cover, $logo],
                default => $cover ?? $logo,
            },
            'inLanguage' => $lang,
            'acceptsReservations' => false,
            'priceRange' => $prices === [] ? null
                : Money::major(min($prices), $currency).'–'.Money::major(max($prices), $currency).' '.$currency,
        ];

        if ($branch !== null) {
            $address = $branch->localized('address', $lang);
            $restaurant += [
                'telephone' => $branch->phone,
                'address' => $address !== '' ? ['@type' => 'PostalAddress', 'streetAddress' => $address] : null,
                'geo' => ['@type' => 'GeoCoordinates', 'latitude' => $branch->lat, 'longitude' => $branch->lng],
                'openingHoursSpecification' => $this->openingHours($branch),
            ];
        }

        $restaurant['hasMenu'] = [
            '@type' => 'Menu',
            'name' => Copy::t('brand.menu', $lang),
            'inLanguage' => $lang,
            'hasMenuSection' => $sections,
        ];

        return array_filter($restaurant, static fn ($v) => $v !== null && $v !== []);
    }

    /**
     * One specification per distinct interval, listing the days it applies to.
     *
     * @return list<array<string, mixed>>
     */
    private function openingHours(Branch $branch): array
    {
        $grouped = [];
        foreach (OpeningHours::DAYS as $day) {
            foreach ($branch->opening_hours[$day] ?? [] as [$open, $close]) {
                // schema.org has no 24:00; a closing time before the opening
                // one already means "past midnight".
                $close = $close === '24:00' ? '23:59' : $close;
                $grouped[$open.'|'.$close][] = 'https://schema.org/'.self::SCHEMA_DAYS[$day];
            }
        }

        $specs = [];
        foreach ($grouped as $key => $days) {
            [$open, $close] = explode('|', $key);
            $specs[] = [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => $days,
                'opens' => $open,
                'closes' => $close,
            ];
        }

        return $specs;
    }
}
