<?php

namespace Database\Factories;

use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;

class RisFactory extends Factory
{
    public function definition(): array
    {
        return ['document_id' => Document::factory()->state(['type' => 'RIS']), 'purpose' => 'Office use'];
    }
}
