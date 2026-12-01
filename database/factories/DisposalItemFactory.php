<?php

namespace Database\Factories;

use App\Models\Disposal;
use App\Models\PropertyRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

class DisposalItemFactory extends Factory
{
    public function definition(): array
    {
        return ['disposal_id' => Disposal::factory(), 'property_record_id' => PropertyRecord::factory(), 'condition' => 'unserviceable'];
    }
}
