<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class ChartOfAccountFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => fake()->unique()->numerify('UACS-########'), 'name' => fake()->words(3, true)];
    }
}
