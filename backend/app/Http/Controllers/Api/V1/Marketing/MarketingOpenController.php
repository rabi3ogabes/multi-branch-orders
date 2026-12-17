<?php

namespace App\Http\Controllers\Api\V1\Marketing;

use App\Domain\Marketing\Attribution\OpenTracker;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /api/v1/marketing/opens {token}: the customer opened a campaign
 * message (tapped the push, or landed on a link carrying ?mc=). Public and
 * throttled; always 204, so it never tells whether a token exists.
 */
final class MarketingOpenController extends Controller
{
    public function __invoke(Request $request, OpenTracker $tracker): Response
    {
        $request->validate(['token' => ['required', 'string', 'max:64']]);

        $tracker->open((string) $request->string('token'));

        return response()->noContent();
    }
}
