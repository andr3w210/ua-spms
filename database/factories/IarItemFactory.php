<?php

namespace Database\Factories;

use App\Models\Iar;
use App\Models\Item;
use App\Models\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

class IarItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'iar_id' => Iar::factory(), 'item_id' => Item::factory(),
            'purchase_order_item_id' => function (array $attributes) {
                $poId = Iar::findOrFail($attributes['iar_id'])->purchase_order_id;

                return PurchaseOrderItem::factory()->create([
                    'purchase_order_id' => $poId,
                    'line_number' => (int) PurchaseOrderItem::where('purchase_order_id', $poId)->max('line_number') + 1,
                ])->id;
            },
            'quantity' => 1, 'unit_cost' => 100,
        ];
    }
}
