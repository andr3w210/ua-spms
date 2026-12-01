<?php

namespace Database\Factories;

use App\Enums\ItemKind;
use App\Models\Category;
use App\Models\ChartOfAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

class ClassificationMappingFactory extends Factory
{
    public function definition(): array
    {
        return ['category_id' => Category::factory(), 'chart_of_account_id' => ChartOfAccount::factory(), 'classification' => ItemKind::Property];
    }
}
