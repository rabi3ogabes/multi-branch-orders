<?php

namespace App\Http\Controllers\Web;

use App\Domain\Seo\BrandTheme;
use App\Domain\Seo\PageLocale;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * /privacy and /account/delete: the privacy policy and the account deletion
 * page the app stores link to. Plain server-rendered pages (no app shell) so
 * they read the same for a reviewer, a crawler and a phone without the app.
 */
class LegalController extends Controller
{
    public function privacy(Request $request): Response
    {
        return $this->page($request, 'privacy', '/privacy');
    }

    public function deleteAccount(Request $request): Response
    {
        return $this->page($request, 'delete', '/account/delete');
    }

    private function page(Request $request, string $page, string $path): Response
    {
        $locale = PageLocale::fromRequest($request);
        $lang = $locale->lang;
        $app = (string) config('app.name');
        $operator = config('platform.privacy.operator');
        $email = config('platform.privacy.contact_email');

        $html = view('web.legal', [
            'locale' => $locale,
            'theme' => new BrandTheme,
            'siteName' => $app,
            'homeUrl' => '/?lang='.$lang,
            'switchUrl' => $path.'?lang='.$locale->other(),
            'page' => $page,
            'path' => $path,
            'title' => __("legal.{$page}.title", [], $lang),
            'replace' => [
                'app' => $app,
                'operator' => is_string($operator) && $operator !== '' ? $operator : $app,
                'location_days' => (int) config('platform.privacy.location_days'),
                'photo_days' => (int) config('platform.privacy.proof_photo_days'),
            ],
            'email' => is_string($email) && $email !== '' ? $email : null,
            'updated' => (string) config('platform.privacy.updated'),
        ])->render();

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Language', $lang)
            ->header('Cache-Control', 'public, max-age=3600')
            ->header('Vary', 'Accept-Language');
    }
}
