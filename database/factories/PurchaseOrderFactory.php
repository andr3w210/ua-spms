<?php

namespace Database\Factories;

use App\Enums\PurchaseOrderStatus;
use App\Models\Document;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

class PurchaseOrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'po_number' => fake()->unique()->numerify('PO-########'),
            'po_date' => today(),
            'document_id' => Document::factory()->state(['type' => 'PO']),
            'supplier_id' => Supplier::factory(),
            'fund_id' => fn (array $attributes) => Document::findOrFail($attributes['document_id'])->fund_id,
            'created_by' => fn (array $attributes) => Document::findOrFail($attributes['document_id'])->created_by,
            'mode_of_procurement' => 'public bidding',
            'delivery_date' => today()->addDays(30),
            'delivery_place' => 'University of Antique',
            'status' => PurchaseOrderStatus::Imported,
        ];
    }
}
