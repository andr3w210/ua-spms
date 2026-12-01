<?php

namespace Database\Factories;

use App\Models\Campus;
use Illuminate\Database\Eloquent\Factories\Factory;

class OfficeFactory extends Factory
{
    public function definition(): array
    {
        return ['campus_id' => Campus::factory(), 'name' => fake()->unique()->company().' Office', 'responsibility_center_code' => fake()->unique()->numerify('RC-####')];
    }
}
