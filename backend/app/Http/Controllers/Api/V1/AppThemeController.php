<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branding\AppTheme;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * GET /app-theme: the look the customer app wears right now: an event's
 * colours, banner and icon, or Sufra's own when no event is on.
 */
class AppThemeController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => AppTheme::payload(AppTheme::current())])
            ->header('Cache-Control', 'public, max-age=300');
    }
}
