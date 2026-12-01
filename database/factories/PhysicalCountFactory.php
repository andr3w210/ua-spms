<?php

namespace Database\Factories;

use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;

class PhysicalCountFactory extends Factory
{
    public function definition(): array
    {
        return ['document_id' => Document::factory()->state(['type' => 'RPCI']), 'count_date' => today()];
    }
}
