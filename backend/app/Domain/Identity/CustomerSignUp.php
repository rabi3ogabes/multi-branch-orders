<?php

namespace App\Domain\Identity;

use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The one way a customer account comes to be: by phone, on first OTP sign-in or first
 * WhatsApp ordering link. An existing staff or driver phone becomes a customer too: one
 * person, one account, several roles.
 */
final class CustomerSignUp
{
    public function forPhone(string $phone, ?string $name = null, ?string $locale = null): User
    {
        return DB::transaction(function () use ($phone, $name, $locale): User {
            $user = User::firstOrCreate(['phone' => $phone], [
                'name' => $name ?? '',
                'type' => UserType::Customer,
                'locale' => $locale ?? app()->getLocale(),
                'is_active' => true,
            ]);
            $user->assignRole(Role::Customer->value);

            return $user;
        });
    }
}
