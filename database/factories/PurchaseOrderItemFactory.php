<?php

namespace Database\Factories;

use App\Enums\ItemClassification;
use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\PurchaseOrder;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

class PurchaseOrderItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'line_number' => 1,
            'unit_id' => Unit::factory(),
            'category_id' => Category::factory(),
            'chart_of_account_id' => ChartOfAccount::factory(),
            'description' => fake()->words(3, true),
            'quantity' => 2,
            'unit_cost' => 100,
            'total' => 200,
            'classification' => ItemClassification::Supply,
            'classification_overridden' => false,
        ];
    }
}
