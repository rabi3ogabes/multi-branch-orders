<?php

use App\Http\Controllers\Web\CrawlerController;
use App\Http\Controllers\Web\LegalController;
use App\Http\Controllers\Web\ShellController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
| The customer web app (see docs/phase5-web-shell.md). These pages are
| public and identical for every visitor, so they run without a session or
| cookies: nothing stops a CDN or the browser from caching them. The admin
| panel (/admin) registers its own routes with the full web stack.
*/
Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
])->group(function (): void {
    Route::get('/', [ShellController::class, 'home'])->name('web.home');
    Route::get('/b/{slug}', [ShellController::class, 'brand'])
        ->where('slug', '[A-Za-z0-9-]+')->name('web.brand');

    Route::get('/t/{code}', [ShellController::class, 'tracking'])->name('web.tracking');
    Route::get('/orders', [ShellController::class, 'orders'])->name('web.orders');
    Route::get('/orders/{code}', [ShellController::class, 'orders'])->name('web.orders.show');
    Route::get('/wallet', [ShellController::class, 'wallet'])->name('web.wallet');
    Route::get('/account', [ShellController::class, 'account'])->name('web.account');
    Route::get('/checkout', [ShellController::class, 'checkout'])->name('web.checkout');

    // Legal pages the app stores link to (server-rendered, no app shell).
    Route::get('/privacy', [LegalController::class, 'privacy'])->name('web.privacy');
    Route::get('/account/delete', [LegalController::class, 'deleteAccount'])->name('web.account.delete');

    Route::get('/sitemap.xml', [CrawlerController::class, 'sitemap'])->name('web.sitemap');
    Route::get('/robots.txt', [CrawlerController::class, 'robots'])->name('web.robots');
    Route::get('/firebase-messaging-sw.js', [CrawlerController::class, 'messagingWorker'])->name('web.push-worker');

    // Any other GET page: the branded 404 (the API and /admin keep theirs).
    Route::get('/{path}', [ShellController::class, 'notFound'])->where('path', '.*')->fallback();
});
