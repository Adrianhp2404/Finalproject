<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\LoyaltyPass;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LoyaltyPass> */
class LoyaltyPassFactory extends Factory
{
    protected $model = LoyaltyPass::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'barbershop_id' => fn (array $attrs) => Customer::find($attrs['customer_id'])->barbershop_id,
            'stamps' => 0,
        ];
    }

    public function stamps(int $n): static
    {
        return $this->state(['stamps' => $n, 'total_stamps' => $n]);
    }
}
