<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class SupplierFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->company(), 'address' => fake()->address(), 'contact_details' => fake()->phoneNumber()];
    }
}
