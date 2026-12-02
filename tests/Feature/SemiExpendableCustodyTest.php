<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Office;
use App\Models\PropertyAssignment;
use App\Models\PropertyRecord;
use App\Models\Setting;
use App\Models\User;
use App\Services\SemiExpendableCustodyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SemiExpendableCustodyTest extends TestCase
{
    use RefreshDatabase;

    public function test_issue_and_return_keep_full_custody_history(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $fund = Fund::factory()->create();
        $initial = Employee::factory()->create();
        $officer = Employee::factory()->create();
        $record = PropertyRecord::factory()->create(['fund_id' => $fund->id, 'classification' => 'semi_expendable_low', 'status' => 'available']);
        PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $initial->id, 'office_id' => $initial->office_id,
            'assigned_at' => '2026-01-01',
        ]);
        $data = [
            'document_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => Office::factory()->create()->id,
            'responsibility_center_code' => 'RC-01', 'issued_by' => $initial->id, 'received_by' => $officer->id,
            'records' => [$record->id],
        ];
        $service = app(SemiExpendableCustodyService::class);
        $ics = $service->post('ICS', $data, User::factory()->create());
        $this->assertSame('issued', $record->fresh()->status);
        $this->assertSame('posted', $ics->status);
        $data['document_date'] = '2026-01-03';
        $data['issued_by'] = $officer->id;
        $data['received_by'] = $initial->id;
        $return = $service->post('RRSP', $data, User::factory()->create());

        $this->assertSame('available', $record->fresh()->status);
        $this->assertSame([$initial->id, $officer->id, $initial->id], $record->assignments()->orderBy('id')->pluck('employee_id')->all());
        $this->assertSame('posted', $return->status);
        $this->assertDatabaseCount('property_document_items', 2);
    }

    public function test_wrong_custodian_does_not_change_property_or_create_document(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $fund = Fund::factory()->create();
        $owner = Employee::factory()->create();
        $other = Employee::factory()->create();
        $recipient = Employee::factory()->create();
        $record = PropertyRecord::factory()->create(['fund_id' => $fund->id, 'classification' => 'semi_expendable_low', 'status' => 'available']);
        PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $owner->id, 'office_id' => $owner->office_id,
            'assigned_at' => '2026-01-01',
        ]);
        $before = Document::count();
        try {
            app(SemiExpendableCustodyService::class)->post('ICS', [
                'document_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => $owner->office_id,
                'responsibility_center_code' => 'RC-01', 'issued_by' => $other->id, 'received_by' => $recipient->id,
                'records' => [$record->id],
            ], User::factory()->create());
            $this->fail('A document from the wrong custodian was posted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('records', $exception->errors());
        }
        $this->assertSame($before, Document::count());
        $this->assertSame('available', $record->fresh()->status);
        $this->assertSame(1, $record->assignments()->count());
    }

    public function test_reversal_restores_previous_custody_without_erasing_history(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $fund = Fund::factory()->create();
        $owner = Employee::factory()->create();
        $recipient = Employee::factory()->create();
        $record = PropertyRecord::factory()->create(['fund_id' => $fund->id, 'classification' => 'semi_expendable_low', 'status' => 'available']);
        PropertyAssignment::factory()->create(['property_record_id' => $record->id, 'employee_id' => $owner->id, 'office_id' => $owner->office_id, 'assigned_at' => '2026-01-01']);
        $user = User::factory()->create();
        $service = app(SemiExpendableCustodyService::class);
        $ics = $service->post('ICS', [
            'document_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => $recipient->office_id,
            'responsibility_center_code' => 'RC-01', 'issued_by' => $owner->id, 'received_by' => $recipient->id,
            'records' => [$record->id],
        ], $user);
        $data = ['document_date' => '2026-01-03', 'reason' => 'Incorrect issuance', 'signatory_id' => $owner->id];
        $reversal = $service->reverse($ics, $data, $user);
        $this->assertSame('posted', $reversal->status);
        $this->assertEquals($ics->id, $reversal->reverses_document_id);
        $this->assertSame('available', $record->fresh()->status);
        $this->assertSame([$owner->id, $recipient->id, $owner->id], $record->assignments()->orderBy('id')->pluck('employee_id')->all());
        $this->expectException(ValidationException::class);
        $service->reverse($ics, $data, $user);
    }

    public function test_reversal_is_blocked_by_later_custody(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $fund = Fund::factory()->create();
        $owner = Employee::factory()->create();
        $recipient = Employee::factory()->create();
        $record = PropertyRecord::factory()->create(['fund_id' => $fund->id, 'classification' => 'semi_expendable_low', 'status' => 'available']);
        PropertyAssignment::factory()->create(['property_record_id' => $record->id, 'employee_id' => $owner->id, 'office_id' => $owner->office_id, 'assigned_at' => '2026-01-01']);
        $user = User::factory()->create();
        $service = app(SemiExpendableCustodyService::class);
        $data = ['document_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => $owner->office_id,
            'responsibility_center_code' => 'RC-01', 'issued_by' => $owner->id, 'received_by' => $recipient->id, 'records' => [$record->id]];
        $ics = $service->post('ICS', $data, $user);
        $data['document_date'] = '2026-01-03';
        $data['issued_by'] = $recipient->id;
        $data['received_by'] = $owner->id;
        $service->post('RRSP', $data, $user);
        $this->expectException(ValidationException::class);
        $service->reverse($ics, ['document_date' => '2026-01-04', 'reason' => 'Incorrect', 'signatory_id' => $owner->id], $user);
    }
}
