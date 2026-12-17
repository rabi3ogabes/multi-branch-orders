<?php

namespace App\Http\Controllers\Web;

use App\Domain\Seo\Sitemap;
use App\Domain\Seo\SiteUrls;
use App\Domain\Seo\WebPushWorker;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * Files fetched by crawlers and browsers rather than people: the sitemap,
 * robots.txt and the push service worker.
 */
class CrawlerController extends Controller
{
    /** Private screens and back-office paths crawlers should skip. */
    private const DISALLOW = ['/t/', '/orders', '/checkout', '/wallet', '/account', '/admin', '/api'];

    public function sitemap(Sitemap $sitemap): Response
    {
        return response($sitemap->render())
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    public function robots(SiteUrls $urls): Response
    {
        $lines = ['User-agent: *', 'Allow: /'];
        foreach (self::DISALLOW as $path) {
            $lines[] = 'Disallow: '.$path;
        }
        $lines[] = '';
        $lines[] = 'Sitemap: '.$urls->to('sitemap.xml');

        return response(implode("\n", $lines)."\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=86400');
    }

    public function messagingWorker(WebPushWorker $worker): Response
    {
        abort_unless($worker->configured(), 404);

        return response($worker->script())
            ->header('Content-Type', 'application/javascript; charset=UTF-8')
            // Browsers re-check workers themselves; never pin a stale config.
            ->header('Cache-Control', 'no-cache')
            ->header('Service-Worker-Allowed', '/');
    }
}
