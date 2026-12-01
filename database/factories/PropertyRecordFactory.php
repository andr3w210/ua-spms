<?php

namespace Database\Factories;

use App\Models\Fund;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

class PropertyRecordFactory extends Factory
{
    public function definition(): array
    {
        return ['item_id' => Item::factory(), 'fund_id' => Fund::factory(), 'property_number' => fake()->unique()->numerify('PROP-########'), 'classification' => 'ppe', 'acquisition_date' => today(), 'acquisition_cost' => 50000, 'status' => 'draft'];
    }
}
