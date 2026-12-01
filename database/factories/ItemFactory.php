<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

class ItemFactory extends Factory
{
    public function definition(): array
    {
        return ['category_id' => Category::factory(), 'unit_id' => Unit::factory(), 'chart_of_account_id' => ChartOfAccount::factory(), 'stock_number' => fake()->unique()->numerify('ST-########'), 'name' => fake()->words(3, true), 'reorder_level' => 10];
    }
}
