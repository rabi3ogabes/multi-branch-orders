<?php

namespace App\Domain\Demo;

use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

/**
 * The seeded demo accounts, offered as one-tap sign-ins on every login page.
 *
 * Only ever on a demo site: the environment is local or demo AND a fixed
 * one-time code is set. Production never lists an account or accepts the
 * fixed code (OtpService refuses it there too).
 */
final class DemoAccounts
{
    /** Phones of the seeded people, in the order the buttons show them. */
    public const PHONES = [
        '+97455000001', // HQ admin
        '+97455000002', // Brand manager
        '+97455000003', // Branch manager
        '+97455000004', // Branch staff
        '+97455000005', // Driver
        '+97455000006', // Driver
        '+97455000007', // Customer
    ];

    public static function enabled(): bool
    {
        $code = config('platform.otp.fixed_code');

        return app()->environment(['local', 'demo']) && is_string($code) && $code !== '';
    }

    public static function code(): string
    {
        return (string) config('platform.otp.fixed_code');
    }

    public static function isDemoPhone(?string $phone): bool
    {
        return in_array($phone, self::PHONES, true);
    }

    /**
     * The accounts that can sign in to [$app], each with its role.
     *
     * @return list<array{name: string, phone: string, role: string}>
     */
    public static function forApp(ClientApp $app): array
    {
        return array_values(self::users()
            ->filter(fn (User $user) => $user->hasAnyRole($app->roles()))
            ->map(fn (User $user) => [
                'name' => (string) $user->name,
                'phone' => (string) $user->phone,
                'role' => (string) $user->getRoleNames()->first(),
            ])
            ->all());
    }

    /**
     * Admin panel accounts (email and password), each with its role. An
     * account whose password was changed (My profile) is left out: its
     * one-press sign-in would fail, and its owner closed that door on purpose.
     *
     * @return list<array{name: string, email: string, password: string, role: string}>
     */
    public static function admins(): array
    {
        return array_values(self::users()
            ->filter(fn (User $user) => $user->email !== null && $user->hasAnyRole([
                Role::HqAdmin->value, Role::BrandManager->value, Role::BranchManager->value,
            ]) && Hash::check(DemoSeeder::PASSWORD, (string) $user->password))
            ->map(fn (User $user) => [
                'name' => (string) $user->name,
                'email' => (string) $user->email,
                'password' => DemoSeeder::PASSWORD,
                'role' => (string) $user->getRoleNames()->first(),
            ])
            ->all());
    }

    /**
     * @return Collection<int, User>
     */
    private static function users(): Collection
    {
        return User::query()
            ->whereIn('phone', self::PHONES)
            ->where('is_active', true)
            ->with('roles')
            ->get()
            ->sortBy(fn (User $user) => array_search($user->phone, self::PHONES, true))
            ->values();
    }
}
