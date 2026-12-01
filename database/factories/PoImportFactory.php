<?php

namespace Database\Factories;

use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class PoImportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'imported_by' => User::factory(),
            'original_name' => 'purchase-order.csv',
            'stored_path' => 'test/purchase-order.csv',
            'sha256' => hash('sha256', fake()->uuid()),
        ];
    }
}
