<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

class StockMovementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'item_id' => Item::factory(),
            'fund_id' => fn (array $attributes) => Document::findOrFail($attributes['document_id'])->fund_id,
            'quantity' => 1,
            'unit_cost' => 100,
            'movement_date' => today(),
        ];
    }
}
