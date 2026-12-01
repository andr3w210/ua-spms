<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Office;
use App\Models\PropertyRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

class PropertyAssignmentFactory extends Factory
{
    public function definition(): array
    {
        return ['property_record_id' => PropertyRecord::factory(), 'employee_id' => Employee::factory(), 'office_id' => Office::factory(), 'document_id' => Document::factory(), 'assigned_at' => today()];
    }
}
