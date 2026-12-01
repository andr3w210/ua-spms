<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class UnitFactory extends Factory
{
    public function definition(): array
    {
        $code = fake()->unique()->numerify('########');

        return ['name' => 'Unit '.$code, 'abbreviation' => 'U'.$code];
    }
}
