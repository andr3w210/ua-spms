<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\PhysicalCount;
use Illuminate\Database\Eloquent\Factories\Factory;

class PhysicalCountItemFactory extends Factory
{
    public function definition(): array
    {
        return ['physical_count_id' => PhysicalCount::factory(), 'item_id' => Item::factory(), 'recorded_quantity' => 1, 'counted_quantity' => 1];
    }
}
