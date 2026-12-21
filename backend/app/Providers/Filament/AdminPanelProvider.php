<?php

namespace App\Providers\Filament;

use App\Domain\Identity\Impersonation\Impersonation;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Http\Controllers\Admin\BrandPrintKitController;
use App\Http\Controllers\Admin\LeaveImpersonationController;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: false)
            ->brandName('Sufra HQ')
            ->brandLogo(fn () => view('filament.brand-logo'))
            ->brandLogoHeight('2.35rem')
            ->favicon(asset('brand/sufra-icon-192.png').'?v='.self::assetVersion('brand/sufra-icon-192.png'))
            ->font('Manrope')
            ->colors([
                // Sufra maroon. Brands keep their own colours in the apps.
                // Drawn by hand: generated from the hex, the scale puts the
                // brand near 800 and its 600 is a rose too light for white
                // text, so every button came out pale pink. Here 600 is the
                // brand itself (#8A1538), 800 and 900 its deep and ink tones.
                'primary' => [
                    50 => 'oklch(0.975 0.012 10.48)',
                    100 => 'oklch(0.945 0.028 10.48)',
                    200 => 'oklch(0.895 0.055 10.48)',
                    300 => 'oklch(0.79 0.1 10.48)',
                    400 => 'oklch(0.66 0.15 10.48)',
                    500 => 'oklch(0.5 0.165 10.48)',
                    600 => 'oklch(0.4157 0.1506 10.48)',
                    700 => 'oklch(0.36 0.13 10.2)',
                    800 => 'oklch(0.3162 0.1092 9.02)',
                    900 => 'oklch(0.2441 0.0791 7.88)',
                    950 => 'oklch(0.19 0.06 7.88)',
                ],
                'gray' => Color::Stone,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('18rem')
            // The bell: requests to HQ and their answers.
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->navigationGroups(AdminNavigationGroup::navigationGroups())
            // The maroon rail and the theme; sections open when pressed, one at a time.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => '<link rel="stylesheet" href="'.e(asset('css/sufra/admin.css')).'?v='.self::assetVersion('css/sufra/admin.css').'">'
                .'<meta name="theme-color" content="#8A1538">')
            // "Viewing as": the bar across the top while an HQ admin signs in as a manager.
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => self::impersonationBar())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => '<script src="'.e(asset('js/sufra/admin-nav.js')).'?v='.self::assetVersion('js/sufra/admin-nav.js').'" defer></script>')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->routes(function (): void {
                // "Back to my account": outside the auth middleware so it always works.
                Route::post('impersonation/leave', LeaveImpersonationController::class)->name('impersonation.leave');
            })
            ->authenticatedRoutes(function (): void {
                // Print-ready sheets, outside the admin chrome so they print at true size.
                Route::get('brands/{brand}/print-kit', BrandPrintKitController::class)->name('brands.print-kit');
            });
    }

    private static function impersonationBar(): string
    {
        $impersonation = app(Impersonation::class);
        $user = Filament::auth()->user();

        if (! $impersonation->isActive() || ! $user instanceof User) {
            return '';
        }

        return view('filament.impersonation-bar', ['viewed' => $impersonation->describe($user)])->render();
    }

    /** Busts the browser cache when a theme file changes. */
    private static function assetVersion(string $path): string
    {
        $file = public_path($path);

        return is_file($file) ? (string) filemtime($file) : '1';
    }
}
