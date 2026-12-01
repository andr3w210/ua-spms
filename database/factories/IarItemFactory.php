<?php

namespace Database\Factories;

use App\Models\Iar;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

class IarItemFactory extends Factory
{
    public function definition(): array
    {
        return ['iar_id' => Iar::factory(), 'item_id' => Item::factory(), 'quantity' => 1, 'unit_cost' => 100];
    }
}
