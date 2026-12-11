<?php

namespace Database\Factories;

use App\Models\Barbershop;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Barbershop> */
class BarbershopFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Barbería '.fake()->unique()->lastName();

        return [
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'name' => $name,
            'stamps_required' => 10,
            'reward_text' => 'Corte de pelo gratis',
            'cooldown_hours' => 12,
            'referral_bonus' => 1,
            'reminder_days' => 21,
            'address' => 'Calle Mayor 1, Madrid',
            'maps_url' => 'https://maps.google.com/?q=40.4168,-3.7038',
            'phone' => '+34 600 000 000',
            'booking_url' => 'https://example.com/reservas',
            'hours' => "L-V 10:00-20:00\nS 10:00-14:00",
            'lat' => 40.4168,
            'lng' => -3.7038,
        ];
    }
}
