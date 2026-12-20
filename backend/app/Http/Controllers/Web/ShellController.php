<?php

namespace App\Http\Controllers\Web;

use App\Domain\Branches\Models\Brand;
use App\Domain\Branding\AppTheme;
use App\Domain\Branding\EverydayLook;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Menu\Support\MenuCache;
use App\Domain\Seo\AppShell;
use App\Domain\Seo\BrandPage;
use App\Domain\Seo\BrandTheme;
use App\Domain\Seo\Copy;
use App\Domain\Seo\PageLocale;
use App\Domain\Seo\SiteUrls;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * The customer web app's HTML: server-rendered, indexable pages for the
 * food court and each brand, and generic `noindex` shells for the app's
 * private screens. The Flutter build takes over in the browser.
 */
class ShellController extends Controller
{
    /** Private screens: their title key under web.pages. */
    private const PRIVATE_PAGES = ['tracking', 'orders', 'wallet', 'account', 'checkout'];

    public function __construct(
        private readonly AppShell $shell,
        private readonly SiteUrls $urls,
    ) {}

    public function home(Request $request): Response
    {
        $locale = PageLocale::fromRequest($request);
        $lang = $locale->lang;
        $site = $this->siteName();

        /** @var Collection<int, Brand> $brands */
        $brands = Brand::withoutGlobalScopes()
            ->where('is_active', true)
            ->orderBy('sort')->orderBy('id')
            ->get(['id', 'slug', 'name_en', 'name_ar', 'tagline_en', 'tagline_ar', 'logo_path', 'updated_at']);
        /** @var Collection<int, Coupon> $offers */
        $offers = Coupon::onStore()->get();
        $event = AppTheme::current();
        $fingerprint = md5(
            $brands->map(fn (Brand $b) => $b->id.'@'.$b->updated_at?->getTimestamp())->implode(',')
            .'|'.$offers->map(fn (Coupon $c) => $c->id.'@'.$c->updated_at?->getTimestamp())->implode(',')
            .'|'.($event === null ? '-' : $event->id.'@'.$event->updated_at?->getTimestamp())
            .'|'.app(EverydayLook::class)->version(),
        );

        $html = $this->shell->remember(['home', $lang, (int) $locale->explicit, $fingerprint], function () use ($brands, $offers, $event, $locale, $lang, $site) {
            $cards = $brands->map(fn (Brand $brand) => [
                'name' => $brand->localized('name', $lang),
                'tagline' => $brand->localized('tagline', $lang) ?: null,
                'logo' => $this->urls->storage($brand->logo_path),
                'url' => $this->urls->to('b/'.$brand->slug, $lang),
            ])->all();

            return view('web.home', [
                ...$this->common($locale, '/'),
                'meta' => [
                    'title' => Copy::t('home.title', $lang, ['app' => $site]),
                    'description' => Copy::t('home.description', $lang, ['app' => $site]),
                    'canonical' => $locale->explicit ? $this->urls->to('/', $lang) : $this->urls->to('/'),
                    'alternates' => $this->urls->alternates('/'),
                    'image' => $this->urls->defaultImage(),
                    'robots' => 'index, follow, max-image-preview:large',
                ],
                'theme' => new BrandTheme(['primary' => $event === null ? app(EverydayLook::class)->colors()['primary'] : $event->primary_color]),
                'event' => $event === null ? null : ['headline' => $event->localized('headline', $lang) ?: $event->localized('name', $lang), 'accent' => $event->accent_color],
                'jsonLd' => [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        ['@type' => 'WebSite', 'name' => $site, 'url' => $this->urls->to('/'), 'inLanguage' => $lang],
                        [
                            '@type' => 'ItemList',
                            'name' => Copy::t('home.restaurants', $lang),
                            'itemListElement' => array_map(
                                static fn (array $card, int $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $card['name'], 'url' => $card['url']],
                                $cards,
                                array_keys($cards),
                            ),
                        ],
                    ],
                ],
                'brands' => $cards,
                'offers' => $offers->map(fn (Coupon $c) => [
                    'code' => $c->code,
                    'headline' => $c->localized('headline', $lang) ?: $c->code,
                    'where' => $c->brand?->localized('name', $lang) ?? Copy::t('home.every_brand', $lang),
                    'first' => $c->first_order_only,
                    'url' => $c->brand === null ? null : $this->urls->to('b/'.$c->brand->slug, $lang),
                ])->all(),
            ])->render();
        });

        return $this->html($html, $locale);
    }

    public function brand(Request $request, BrandPage $pages, MenuCache $menus, string $slug): Response
    {
        $locale = PageLocale::fromRequest($request);

        $brand = Brand::withoutGlobalScopes()->where('slug', $slug)->where('is_active', true)->first();
        if ($brand === null) {
            return $this->notFound($request);
        }

        $parts = ['brand', $brand->id, (int) $brand->updated_at?->getTimestamp(), 'v'.$menus->version($brand->id), $locale->lang, (int) $locale->explicit];
        $html = $this->shell->remember($parts, function () use ($pages, $brand, $locale) {
            $page = $pages->build($brand, $locale);
            $path = 'b/'.$brand->slug;

            return view('web.brand', [
                ...$this->common($locale, $path),
                'meta' => [
                    'title' => $page['title'],
                    'description' => $page['description'],
                    'canonical' => $page['canonical'],
                    'alternates' => $page['alternates'],
                    'image' => $page['image'],
                    'card' => $page['card'],
                    'robots' => 'index, follow, max-image-preview:large',
                ],
                'theme' => $page['theme'],
                'jsonLd' => $page['json_ld'],
                'page' => $page,
                // In-page anchors must point at this exact URL: <base href="/">
                // would otherwise send "#section" links to the home page.
                'selfUrl' => '/'.$path.($locale->explicit ? '?lang='.$locale->lang : ''),
            ])->render();
        });

        return $this->html($html, $locale);
    }

    /** `/t/{code}`: public tracking. The order is only ever loaded by the app. */
    public function tracking(Request $request): Response
    {
        return $this->privatePage($request, 'tracking');
    }

    public function orders(Request $request): Response
    {
        return $this->privatePage($request, 'orders');
    }

    public function wallet(Request $request): Response
    {
        return $this->privatePage($request, 'wallet');
    }

    public function account(Request $request): Response
    {
        return $this->privatePage($request, 'account');
    }

    public function checkout(Request $request): Response
    {
        return $this->privatePage($request, 'checkout');
    }

    /** The branded 404, for unknown brands and any unmatched page. */
    public function notFound(Request $request): Response
    {
        // The API and the admin panel keep their own 404s.
        abort_if($request->is('api', 'api/*', 'admin', 'admin/*'), 404);

        $locale = PageLocale::fromRequest($request);
        $lang = $locale->lang;

        $html = view('web.not-found', [
            ...$this->common($locale, null),
            'meta' => $this->privateMeta(Copy::t('not_found.title', $lang).' · '.$this->siteName(), $lang),
            'theme' => new BrandTheme,
            'jsonLd' => null,
        ])->render();

        return $this->html($html, $locale, 404)->header('X-Robots-Tag', 'noindex')
            ->header('Cache-Control', 'no-cache');
    }

    private function privatePage(Request $request, string $page): Response
    {
        assert(in_array($page, self::PRIVATE_PAGES, true));

        $locale = PageLocale::fromRequest($request);
        $lang = $locale->lang;
        $heading = Copy::t('pages.'.$page, $lang);

        // Nothing request-specific is rendered (no order code, no customer),
        // so one cached copy per page and language serves everyone.
        $html = $this->shell->remember(['private', $page, $lang], fn () => view('web.generic', [
            ...$this->common($locale, null),
            'meta' => $this->privateMeta($heading.' · '.$this->siteName(), $lang),
            'theme' => new BrandTheme,
            'jsonLd' => null,
            'heading' => $heading,
        ])->render());

        return $this->html($html, $locale)->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * @return array{title: string, description: string, canonical: null, alternates: array<string, string>, image: string, robots: string}
     */
    private function privateMeta(string $title, string $lang): array
    {
        return [
            'title' => $title,
            'description' => Copy::t('pages.description', $lang, ['app' => $this->siteName()]),
            'canonical' => null,
            'alternates' => [],
            'image' => $this->urls->defaultImage(),
            'robots' => 'noindex, nofollow',
        ];
    }

    /**
     * View data every page shares.
     *
     * @return array<string, mixed>
     */
    private function common(PageLocale $locale, ?string $path): array
    {
        return [
            'locale' => $locale,
            'siteName' => $this->siteName(),
            'appBuilt' => $this->shell->built(),
            'homeUrl' => '/?lang='.$locale->lang,
            'switchUrl' => $path !== null ? '/'.ltrim($path, '/').'?lang='.$locale->other() : null,
            'year' => now()->year,
        ];
    }

    private function html(string $html, PageLocale $locale, int $status = 200): Response
    {
        $response = response($html, $status)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Language', $locale->lang)
            ->header('Cache-Control', 'public, max-age=300');

        // Without ?lang the language came from the browser.
        if (! $locale->explicit) {
            $response->header('Vary', 'Accept-Language');
        }

        return $response;
    }

    private function siteName(): string
    {
        return (string) config('app.name');
    }
}
