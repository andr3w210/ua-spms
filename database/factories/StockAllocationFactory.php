<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

class StockAllocationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'receipt_movement_id' => StockMovement::factory(),
            'issue_movement_id' => function (array $attributes) {
                $receipt = StockMovement::findOrFail($attributes['receipt_movement_id']);

                return StockMovement::factory()->create([
                    'item_id' => $receipt->item_id,
                    'fund_id' => $receipt->fund_id,
                    'document_id' => Document::factory()->state(['fund_id' => $receipt->fund_id]),
                    'quantity' => -1,
                ])->id;
            },
            'quantity' => 1,
        ];
    }
}
