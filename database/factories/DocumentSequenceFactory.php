<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class DocumentSequenceFactory extends Factory
{
    public function definition(): array
    {
        return ['document_type' => fake()->unique()->numerify('TEST-#######'), 'period' => now()->format('Y-m'), 'last_number' => 0];
    }
}
