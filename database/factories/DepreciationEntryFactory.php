<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\PropertyRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

class DepreciationEntryFactory extends Factory
{
    public function definition(): array
    {
        return ['property_record_id' => PropertyRecord::factory(), 'document_id' => Document::factory()->state(['type' => 'depreciation']), 'period' => today()->startOfMonth(), 'amount' => 100];
    }
}
