<?php

namespace Database\Factories;

use App\Models\Fund;
use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class DocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => 'IAR',
            'document_number' => fake()->unique()->numerify('DOC-########'),
            'document_date' => today(),
            'fund_id' => Fund::factory(),
            'office_id' => Office::factory(),
            'entity_name' => 'University of Antique',
            'fund_cluster' => '01',
            'responsibility_center_code' => 'TEST-RC',
            'status' => 'draft',
            'created_by' => User::factory(),
        ];
    }
}
