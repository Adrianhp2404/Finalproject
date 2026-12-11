<?php

namespace Database\Factories;

use App\Models\Barbershop;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Customer> */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'barbershop_id' => Barbershop::factory(),
            'name' => fake()->firstName().' '.fake()->lastName(),
            'phone' => '+346'.fake()->unique()->numerify('########'),
            'email' => null,
            'consent_at' => now(),
        ];
    }
}
