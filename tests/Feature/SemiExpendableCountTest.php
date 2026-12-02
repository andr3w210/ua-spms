<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Fund;
use App\Models\PropertyAssignment;
use App\Models\PropertyRecord;
use App\Models\Setting;
use App\Models\User;
use App\Services\SemiExpendableCountService;
use App\Services\SemiExpendableCustodyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class SemiExpendableCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_count_records_missing_item_without_changing_custody(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $fund = Fund::factory()->create();
        $employee = Employee::factory()->create();
        $record = PropertyRecord::factory()->create(['fund_id' => $fund->id, 'classification' => 'semi_expendable_high', 'status' => 'issued']);
        $assignment = PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $employee->id,
            'office_id' => $employee->office_id, 'assigned_at' => '2026-01-01',
        ]);
        $count = app(SemiExpendableCountService::class)->post([
            'count_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => $employee->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $employee->id,
            'items' => [['property_record_id' => $record->id, 'assignment_id' => $assignment->id, 'found' => '0', 'remarks' => 'Not located']],
        ], User::factory()->create());

        $this->assertSame('posted', $count->document->status);
        $this->assertFalse($count->propertyItems()->sole()->found);
        $this->assertSame('issued', $record->fresh()->status);
        $this->assertSame(1, $record->assignments()->count());
        $this->expectException(LogicException::class);
        $count->propertyItems()->sole()->update(['found' => true]);
    }

    public function test_count_must_include_all_items_in_the_office_and_fund(): void
    {
        $fund = Fund::factory()->create();
        $employee = Employee::factory()->create();
        $records = PropertyRecord::factory()->count(2)->create(['fund_id' => $fund->id, 'classification' => 'semi_expendable_low', 'status' => 'available']);
        foreach ($records as $record) {
            PropertyAssignment::factory()->create(['property_record_id' => $record->id, 'employee_id' => $employee->id, 'office_id' => $employee->office_id, 'assigned_at' => '2026-01-01']);
        }
        $this->expectException(ValidationException::class);
        app(SemiExpendableCountService::class)->post([
            'count_date' => '2026-01-03', 'fund_id' => $fund->id, 'office_id' => $employee->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $employee->id,
            'items' => [['property_record_id' => $records[0]->id, 'assignment_id' => $records[0]->assignments()->first()->id, 'found' => '1']],
        ], User::factory()->create());
    }

    public function test_custody_change_cannot_be_backdated_before_a_count(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $fund = Fund::factory()->create();
        $employee = Employee::factory()->create();
        $recipient = Employee::factory()->create();
        $record = PropertyRecord::factory()->create(['fund_id' => $fund->id, 'classification' => 'semi_expendable_low', 'status' => 'available']);
        $assignment = PropertyAssignment::factory()->create(['property_record_id' => $record->id, 'employee_id' => $employee->id, 'office_id' => $employee->office_id, 'assigned_at' => '2026-01-01']);
        $user = User::factory()->create();
        app(SemiExpendableCountService::class)->post([
            'count_date' => '2026-01-03', 'fund_id' => $fund->id, 'office_id' => $employee->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $employee->id,
            'items' => [['property_record_id' => $record->id, 'assignment_id' => $assignment->id, 'found' => '1']],
        ], $user);
        $this->expectException(ValidationException::class);
        app(SemiExpendableCustodyService::class)->post('ICS', [
            'document_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => $recipient->office_id,
            'responsibility_center_code' => 'RC-01', 'issued_by' => $employee->id,
            'received_by' => $recipient->id, 'records' => [$record->id],
        ], $user);
    }

    public function test_stale_count_is_rejected_when_custody_changes(): void
    {
        $fund = Fund::factory()->create();
        $employee = Employee::factory()->create();
        $record = PropertyRecord::factory()->create(['fund_id' => $fund->id, 'classification' => 'semi_expendable_low', 'status' => 'available']);
        $old = PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $employee->id,
            'office_id' => $employee->office_id, 'assigned_at' => '2026-01-01',
        ]);
        PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $employee->id,
            'office_id' => $employee->office_id, 'assigned_at' => '2026-01-02',
        ]);
        $this->expectException(ValidationException::class);
        app(SemiExpendableCountService::class)->post([
            'count_date' => '2026-01-03', 'fund_id' => $fund->id, 'office_id' => $employee->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $employee->id,
            'items' => [['property_record_id' => $record->id, 'assignment_id' => $old->id, 'found' => '1']],
        ], User::factory()->create());
    }

    public function test_count_date_cannot_precede_current_custody(): void
    {
        $fund = Fund::factory()->create();
        $employee = Employee::factory()->create();
        $record = PropertyRecord::factory()->create(['fund_id' => $fund->id, 'classification' => 'semi_expendable_low', 'status' => 'available']);
        $assignment = PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $employee->id,
            'office_id' => $employee->office_id, 'assigned_at' => '2026-01-02',
        ]);
        $this->expectException(ValidationException::class);
        app(SemiExpendableCountService::class)->post([
            'count_date' => '2026-01-01', 'fund_id' => $fund->id, 'office_id' => $employee->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $employee->id,
            'items' => [['property_record_id' => $record->id, 'assignment_id' => $assignment->id, 'found' => '1']],
        ], User::factory()->create());
    }
}
