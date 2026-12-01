<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

class IarFactory extends Factory
{
    public function definition(): array
    {
        return ['document_id' => Document::factory(), 'supplier_id' => Supplier::factory()];
    }
}
