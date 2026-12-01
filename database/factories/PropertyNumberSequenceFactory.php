<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class PropertyNumberSequenceFactory extends Factory
{
    public function definition(): array
    {
        return ['property_type' => fake()->unique()->numerify('test-#######'), 'year' => now()->year, 'last_number' => 0];
    }
}
