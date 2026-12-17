<?php

namespace App\Domain\Notifications\WhatsApp;

use App\Domain\Branches\Models\Brand;
use App\Domain\Identity\CustomerSignUp;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppContact;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppLinkToken;
use Illuminate\Support\Str;

/**
 * Pre-authenticated ordering links: a random token (only its SHA-256 is stored), bound to
 * the phone that asked for it, usable once within `whatsapp.ordering.link_ttl_minutes`.
 * The customer web app opens /wa/{token}?b={brand} and trades the token for a session
 * at POST /api/v1/auth/whatsapp-link.
 */
final class OrderingLinks
{
    public function __construct(private readonly CustomerSignUp $signUp) {}

    /** The link for this contact, or null when their account is switched off. */
    public function issue(WhatsAppContact $contact, ?Brand $brand, string $locale): ?string
    {
        $user = $contact->user ?? $this->signUp->forPhone($contact->phone, $contact->profile_name, $locale);
        if (! $user->is_active) {
            return null;
        }

        if ($contact->user_id !== $user->id) {
            $contact->user()->associate($user)->save();
        }

        $token = Str::random(48);

        WhatsAppLinkToken::create([
            'token_hash' => WhatsAppLinkToken::hash($token),
            'phone' => $contact->phone,
            'user_id' => $user->id,
            'brand_id' => $brand?->id,
            'expires_at' => now()->addMinutes(self::ttlMinutes()),
        ]);

        $url = rtrim((string) config('app.url'), '/').'/wa/'.$token;

        return $brand === null ? $url : $url.'?b='.rawurlencode($brand->slug);
    }

    /**
     * Uses the token up. Null when it is unknown, expired, already used, or its phone no
     * longer belongs to the account.
     */
    public function redeem(string $token): ?WhatsAppLinkToken
    {
        $link = WhatsAppLinkToken::query()->with(['user', 'brand'])->where('token_hash', WhatsAppLinkToken::hash($token))->first();

        if ($link === null || $link->used_at !== null || $link->expires_at->isPast() || $link->user->phone !== $link->phone) {
            return null;
        }

        // Atomic: of two simultaneous requests with the same link, only one wins.
        $claimed = WhatsAppLinkToken::query()
            ->whereKey($link->id)
            ->whereNull('used_at')
            ->update(['used_at' => now(), 'updated_at' => now()]);

        return $claimed === 1 ? $link : null;
    }

    public static function ttlMinutes(): int
    {
        return (int) config('whatsapp.ordering.link_ttl_minutes', 30);
    }
}
