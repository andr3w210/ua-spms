<?php

namespace Database\Factories;

use App\Models\Office;
use Illuminate\Database\Eloquent\Factories\Factory;

class EmployeeFactory extends Factory
{
    public function definition(): array
    {
        return ['office_id' => Office::factory(), 'employee_number' => fake()->unique()->numerify('EMP-########'), 'name' => fake()->name(), 'position' => fake()->jobTitle()];
    }
}
