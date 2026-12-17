<?php

namespace App\Domain\Seo;

use App\Domain\Branches\Models\Brand;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use XMLWriter;

/**
 * sitemap.xml: the food court and every active brand's storefront, once per
 * language, each entry naming its alternates (ar, en, x-default).
 */
final class Sitemap
{
    public function __construct(private readonly SiteUrls $urls) {}

    public function render(): string
    {
        /** @var Collection<int, Brand> $brands */
        $brands = Brand::withoutGlobalScopes()
            ->where('is_active', true)
            ->orderBy('sort')->orderBy('id')
            ->get(['id', 'slug', 'updated_at']);

        $ids = $brands->map(fn (Brand $brand) => $brand->id)->values()->all();
        $products = $this->latestByBrand(Product::class, $ids);
        $categories = $this->latestByBrand(Category::class, $ids);

        $pages = [];
        $siteChanged = null;
        foreach ($brands as $brand) {
            $changed = collect([$brand->updated_at, $products->get($brand->id), $categories->get($brand->id)])
                ->filter()
                ->map(fn ($at) => CarbonImmutable::parse($at))
                ->max();
            $siteChanged = $changed !== null && ($siteChanged === null || $changed->greaterThan($siteChanged)) ? $changed : $siteChanged;
            $pages[] = ['path' => 'b/'.$brand->slug, 'changed' => $changed];
        }
        array_unshift($pages, ['path' => '/', 'changed' => $siteChanged]);

        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xml->writeAttribute('xmlns:xhtml', 'http://www.w3.org/1999/xhtml');

        foreach ($pages as $page) {
            $alternates = $this->urls->alternates($page['path']);
            foreach (PageLocale::SUPPORTED as $lang) {
                $xml->startElement('url');
                $xml->writeElement('loc', $alternates[$lang]);
                if ($page['changed'] !== null) {
                    $xml->writeElement('lastmod', $page['changed']->utc()->toAtomString());
                }
                foreach ($alternates as $hreflang => $href) {
                    $xml->startElement('xhtml:link');
                    $xml->writeAttribute('rel', 'alternate');
                    $xml->writeAttribute('hreflang', $hreflang);
                    $xml->writeAttribute('href', $href);
                    $xml->endElement();
                }
                $xml->endElement();
            }
        }

        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    /**
     * Latest update per brand for a menu table.
     *
     * @param  class-string<Product|Category>  $model
     * @param  array<int, int>  $brandIds
     * @return Collection<int, string>
     */
    private function latestByBrand(string $model, array $brandIds): Collection
    {
        if ($brandIds === []) {
            return collect();
        }

        /** @var Collection<int, string> */
        return $model::withoutGlobalScopes()
            ->whereIn('brand_id', $brandIds)
            ->groupBy('brand_id')
            ->selectRaw('brand_id, max(updated_at) as changed_at')
            ->pluck('changed_at', 'brand_id');
    }
}
