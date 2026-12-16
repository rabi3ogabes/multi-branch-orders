<?php

namespace App\Domain\Identity\Enums;

/**
 * Which app a token was issued to. Becomes the token's ability (`app:driver`),
 * so a customer token can never call driver endpoints.
 */
enum ClientApp: string
{
    case Customer = 'customer';
    case Driver = 'driver';
    case Restaurant = 'restaurant';

    public function ability(): string
    {
        return 'app:'.$this->value;
    }

    /** Customers sign up on first sign-in; staff and drivers are invited by HQ. */
    public function allowsSignUp(): bool
    {
        return $this === self::Customer;
    }

    /**
     * @return list<string>
     */
    public function roles(): array
    {
        return match ($this) {
            self::Customer => [Role::Customer->value],
            self::Driver => [Role::Driver->value],
            self::Restaurant => Role::restaurantRoles(),
        };
    }
}
