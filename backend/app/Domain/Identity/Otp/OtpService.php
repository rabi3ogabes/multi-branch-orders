<?php

namespace App\Domain\Identity\Otp;

use App\Domain\Identity\Models\OtpCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Issues and checks one-time codes.
 *
 * - Only an HMAC of the code is stored (keyed with APP_KEY), never the code.
 * - A code expires after `ttl_seconds` and dies after `max_attempts` wrong tries.
 * - Issuing a new code retires the previous unused ones for that phone.
 * - Comparison is constant-time.
 */
final class OtpService
{
    public function __construct(private readonly OtpSender $sender) {}

    /**
     * @return array{expires_in: int, resend_in: int}
     */
    public function issue(string $phone, OtpChannel $channel, string $locale, ?string $ip = null): array
    {
        $code = $this->generate();
        $ttl = (int) config('platform.otp.ttl_seconds', 300);

        DB::transaction(function () use ($phone, $channel, $code, $ttl, $ip): void {
            OtpCode::where('phone', $phone)->whereNull('consumed_at')->update(['consumed_at' => now()]);
            OtpCode::create([
                'phone' => $phone,
                'code_hash' => $this->hash($phone, $code),
                'channel' => $channel->value,
                'expires_at' => CarbonImmutable::now()->addSeconds($ttl),
                'ip' => $ip,
            ]);
        });

        $this->sender->send($phone, $code, $channel, $locale);

        return ['expires_in' => $ttl, 'resend_in' => (int) config('platform.otp.resend_after_seconds', 60)];
    }

    /**
     * Checks a code and consumes it on success.
     */
    public function verify(string $phone, string $code): OtpResult
    {
        $otp = OtpCode::where('phone', $phone)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if ($otp === null || $otp->expires_at->isPast()) {
            return OtpResult::Expired;
        }

        $max = (int) config('platform.otp.max_attempts', 5);
        if ($otp->attempts >= $max) {
            return OtpResult::TooManyAttempts;
        }

        if (! hash_equals($otp->code_hash, $this->hash($phone, $code))) {
            $otp->increment('attempts');

            return $otp->attempts >= $max ? OtpResult::TooManyAttempts : OtpResult::Invalid;
        }

        // Consume atomically so the same code can't sign in twice in a race.
        $consumed = OtpCode::whereKey($otp->id)->whereNull('consumed_at')->update(['consumed_at' => now()]);

        return $consumed === 1 ? OtpResult::Valid : OtpResult::Expired;
    }

    private function generate(): string
    {
        $fixed = config('platform.otp.fixed_code');
        if (is_string($fixed) && $fixed !== '' && app()->environment(['local', 'testing'])) {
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
