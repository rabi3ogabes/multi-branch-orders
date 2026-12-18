<?php

namespace App\Http\Middleware;

use App\Domain\Loyalty\Models\LoyaltyPartner;
use App\Domain\Loyalty\Partners\PartnerSignature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A loyalty partner's call: its key in X-Sufra-Partner and the body signed
 * with its secret in X-Sufra-Signature (see PartnerSignature). Anything
 * else is a 401 that says nothing about which part was wrong.
 */
class AuthenticateLoyaltyPartner
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header(PartnerSignature::KEY_HEADER, '');
        $partner = $key === '' ? null : LoyaltyPartner::query()->where('key', $key)->where('is_active', true)->first();

        if ($partner === null || ! PartnerSignature::verify($partner->secret, $request->getContent(), $request->header(PartnerSignature::HEADER), time())) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($partner->last_used_at === null || $partner->last_used_at->lt(now()->subMinute())) {
            $partner->forceFill(['last_used_at' => now()])->saveQuietly();
        }
        $request->attributes->set('loyalty_partner', $partner);

        return $next($request);
    }
}
