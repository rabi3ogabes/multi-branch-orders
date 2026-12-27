<?php

namespace App\Domain\Identity\Otp;

use App\Domain\Demo\DemoAccounts;
use App\Domain\Identity\Models\OtpCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Issues and checks one-time codes.
 *
 * - Only an HMAC of the code is stored (keyed with APP_KEY), never the code.
 * - A code expires after `ttl_seconds` and dies after `max_attempts` wrong tries.
 * - Issuing a new code retires the previous unused ones for that phone.
 * - A phone gets at most one new code per `resend_after_seconds`: asking
 *   sooner returns the live code's timing and sends nothing.
 * - Wrong tries add up across codes: `security.otp_lock_failures` wrong codes
 *   within `security.otp_lock_minutes` lock the phone (no code is sent or
 *   accepted) until the oldest of those tries leaves the window.
 * - Comparison is constant-time.
 * - `deliver: false` records a decoy code that is never sent (numbers that
 *   may not sign in to a staff app), so verify answers exactly as it would
 *   for a registered number and cannot be used to find out who is one.
 */
final class OtpService
{
    public function __construct(private readonly OtpSender $sender) {}

    /**
     * @return array{expires_in: int, resend_in: int}
     *
     * @throws OtpNotSent when the code could not be delivered
     */
    public function issue(string $phone, OtpChannel $channel, string $locale, ?string $ip = null, bool $deliver = true): array
    {
        $now = CarbonImmutable::now();
        $ttl = (int) config('platform.otp.ttl_seconds', 300);
        $cooldown = (int) config('platform.otp.resend_after_seconds', 60);

        if ($this->lockedFor($phone, $now) > 0) {
            return ['expires_in' => $ttl, 'resend_in' => $cooldown];
        }

        $live = $this->latestLive($phone);
        if ($live !== null && $live->created_at->addSeconds($cooldown)->isAfter($now)) {
            return [
                'expires_in' => max(0, (int) $now->diffInSeconds($live->expires_at)),
                'resend_in' => max(1, (int) ceil($now->diffInSeconds($live->created_at->addSeconds($cooldown)))),
            ];
        }

        $code = $this->generate($phone);

        DB::transaction(function () use ($phone, $channel, $code, $ttl, $ip, $now): void {
            OtpCode::where('phone', $phone)->whereNull('consumed_at')->update(['consumed_at' => $now]);
            OtpCode::create([
                'phone' => $phone,
                'code_hash' => $this->hash($phone, $code),
                'channel' => $channel->value,
                'expires_at' => $now->addSeconds($ttl),
                'ip' => $ip,
            ]);
        });

        $timing = ['expires_in' => $ttl, 'resend_in' => $cooldown];

        // A demo account's number may be somebody's: its code is never sent.
        if ($deliver && ! $this->isDemoAccount($phone)) {
            try {
                $this->sender->send($phone, $code, $channel, $locale);
            } catch (Throwable $e) {
                throw new OtpNotSent($timing, $e);
            }
        }

        return $timing;
    }

    /**
     * Checks a code and consumes it on success.
     */
    public function verify(string $phone, string $code): OtpResult
    {
        if ($this->lockedFor($phone, CarbonImmutable::now()) > 0) {
            return OtpResult::Locked;
        }

        $otp = $this->latestLive($phone);

        if ($otp === null || $otp->expires_at->isPast()) {
            return OtpResult::Expired;
        }

        $max = (int) config('platform.otp.max_attempts', 5);
        if ($otp->attempts >= $max) {
            return OtpResult::TooManyAttempts;
        }

        if (! hash_equals($otp->code_hash, $this->hash($phone, $code))) {
            $otp->increment('attempts');

            if ($this->lockedFor($phone, CarbonImmutable::now()) > 0) {
                return OtpResult::Locked;
            }

            return $otp->attempts >= $max ? OtpResult::TooManyAttempts : OtpResult::Invalid;
        }

        // Consume atomically so the same code can't sign in twice in a race.
        $consumed = OtpCode::whereKey($otp->id)->whereNull('consumed_at')->update(['consumed_at' => now()]);

        return $consumed === 1 ? OtpResult::Valid : OtpResult::Expired;
    }

    /**
     * Whole minutes until the phone may try again (0 = not locked). Counts the
     * wrong tries on every code issued inside the lock window.
     *
     * @phpstan-impure reads the attempt counters, which verify() just changed
     */
    public function lockedFor(string $phone, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $limit = max(1, (int) config('platform.defaults.security.otp_lock_failures', 10));
        $window = max(1, (int) config('platform.defaults.security.otp_lock_minutes', 30));

        $codes = OtpCode::query()
            ->where('phone', $phone)
            ->where('created_at', '>=', $now->subMinutes($window))
            ->where('attempts', '>', 0)
            ->orderByDesc('id')
            ->get(['id', 'attempts', 'created_at']);

        $failures = 0;
        foreach ($codes as $otp) {
            $failures += $otp->attempts;
            if ($failures >= $limit) {
                // Locked until the code that crossed the line leaves the window.
                $until = $otp->created_at->addMinutes($window);

                return max(1, (int) ceil($now->diffInSeconds($until) / 60));
            }
        }

        return 0;
    }

    /**
     * Gives up on the phone's live code, so asking again sends a new one at
     * once instead of pointing at a code that never arrived.
     */
    public function retire(string $phone): void
    {
        OtpCode::where('phone', $phone)->whereNull('consumed_at')->update(['consumed_at' => now()]);
    }

    private function latestLive(string $phone): ?OtpCode
    {
        return OtpCode::where('phone', $phone)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();
    }

    private function isDemoAccount(string $phone): bool
    {
        return DemoAccounts::enabled() && DemoAccounts::isDemoPhone($phone);
    }

    /**
     * The fixed code of a demo site, while no real codes go out. Once they do
     * (WhatsApp), only the demo accounts keep it: anybody else gets their own.
     */
    private function generate(string $phone): string
    {
        $fixed = config('platform.otp.fixed_code');
        if (is_string($fixed) && $fixed !== '' && app()->environment(['local', 'testing', 'demo'])
            && (config('platform.otp.driver') === 'log' || $this->isDemoAccount($phone))) {
            return $fixed;
        }

        $length = (int) config('platform.otp.length', 6);

        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }

    private function hash(string $phone, string $code): string
    {
        return hash_hmac('sha256', $phone.'|'.$code, (string) config('app.key'));
    }
}
