<?php

namespace Database\Factories;

use App\Domain\Customers\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory()->customer(),
            'referral_code' => Customer::newReferralCode(),
        ];
    }
}
