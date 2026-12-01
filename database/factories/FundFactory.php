<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class FundFactory extends Factory
{
    public function definition(): array
    {
        return ['code' => fake()->unique()->numerify('FUND-#######'), 'name' => fake()->words(3, true), 'fund_cluster' => fake()->numerify('##')];
    }
}
