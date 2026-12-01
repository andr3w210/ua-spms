<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

class DocumentSignatoryFactory extends Factory
{
    public function definition(): array
    {
        return ['document_id' => Document::factory(), 'employee_id' => Employee::factory(), 'role' => 'requested_by', 'name' => fake()->name(), 'position' => fake()->jobTitle()];
    }
}
