<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

class IarFactory extends Factory
{
    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'document_id' => Document::factory(),
            'supplier_id' => fn (array $attributes) => PurchaseOrder::findOrFail($attributes['purchase_order_id'])->supplier_id,
        ];
    }
}
