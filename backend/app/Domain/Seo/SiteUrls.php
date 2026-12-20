<?php

namespace App\Domain\Seo;

/**
 * Absolute, host-stable URLs for canonical links, hreflang, the sitemap and
 * social cards. Built from APP_URL rather than the request, so a proxy or a
 * stray Host header never leaks into what search engines index.
 */
final class SiteUrls
{
    public function root(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    public function to(string $path, ?string $lang = null): string
    {
        $path = '/'.ltrim($path, '/');

        return $this->root().($path === '/' ? '/' : $path).($lang !== null ? '?lang='.$lang : '');
    }

    /**
     * hreflang alternates for one page: each language plus x-default (the
     * negotiated URL without `?lang`).
     *
     * @return array<string, string>
     */
    public function alternates(string $path): array
    {
        $links = [];
        foreach (PageLocale::SUPPORTED as $lang) {
            $links[$lang] = $this->to($path, $lang);
        }
        $links['x-default'] = $this->to($path);

        return $links;
    }

    /** A file under storage/app/public, as served through the storage link. */
    public function storage(?string $path): ?string
    {
        return $path !== null && $path !== '' ? $this->to('storage/'.ltrim($path, '/')) : null;
    }

    /**
     * The platform's 1200×630 share card, for pages without a picture of
     * their own. Its source is brand/share-card/share-card.html.
     */
    public function defaultImage(): string
    {
        return $this->to('brand/sufra-share.jpg');
    }
}
