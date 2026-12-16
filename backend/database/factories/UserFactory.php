<?php

namespace Database\Factories;

use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+9665'.fake()->unique()->numerify('########'),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'type' => UserType::Customer,
            'locale' => 'ar',
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null, 'phone_verified_at' => null]);
    }

    public function customer(): static
    {
        return $this->state(fn () => ['type' => UserType::Customer, 'email' => null, 'password' => null])
            ->afterCreating(fn (User $user) => $user->assignRole(Role::Customer->value));
    }

    public function driver(): static
    {
        return $this->state(fn () => ['type' => UserType::Driver])
            ->afterCreating(fn (User $user) => $user->assignRole(Role::Driver->value));
    }

    public function staff(Role $role, ?int $companyId = null): static
    {
        return $this->state(fn () => ['type' => UserType::Staff, 'company_id' => $companyId])
            ->afterCreating(fn (User $user) => $user->assignRole($role->value));
    }
}
