<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\Ris;
use Illuminate\Database\Eloquent\Factories\Factory;

class RisItemFactory extends Factory
{
    public function definition(): array
    {
        return ['ris_id' => Ris::factory(), 'item_id' => Item::factory(), 'quantity_requested' => 1, 'quantity_issued' => 0];
    }
}
