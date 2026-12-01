<?php

namespace Database\Factories;

use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;

class DisposalFactory extends Factory
{
    public function definition(): array
    {
        return ['document_id' => Document::factory()->state(['type' => 'IIRUP']), 'approval_status' => 'draft'];
    }
}
