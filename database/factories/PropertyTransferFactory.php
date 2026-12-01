<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\Employee;
use App\Models\PropertyRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

class PropertyTransferFactory extends Factory
{
    public function definition(): array
    {
        return ['document_id' => Document::factory()->state(['type' => 'PTR']), 'property_record_id' => PropertyRecord::factory(), 'from_employee_id' => Employee::factory(), 'to_employee_id' => Employee::factory()];
    }
}
