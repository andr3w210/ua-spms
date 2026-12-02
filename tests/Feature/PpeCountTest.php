<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Item;
use App\Models\PropertyAssignment;
use App\Models\PropertyRecord;
use App\Models\User;
use App\Services\PpeCountService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PpeCountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_approved_missing_variance_is_reversible_and_audited(): void
    {
        $preparer = User::factory()->create();
        $preparer->assignRole('Property Custodian');
        $approver = User::factory()->create();
        $approver->assignRole('Approving Authority');
        Employee::factory()->create(['user_id' => $approver->id]);
        $counter = Employee::factory()->create();
        $fund = Fund::factory()->create();
        $record = PropertyRecord::factory()->create([
            'classification' => 'ppe', 'fund_id' => $fund->id, 'status' => 'issued',
            'acquisition_cost' => '50000.00', 'acquisition_date' => '2025-01-01',
        ]);
        $assignment = PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $counter->id,
            'office_id' => $counter->office_id, 'assigned_at' => '2025-01-01',
        ]);
        $service = app(PpeCountService::class);
        $count = $service->create([
            'count_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => $counter->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $counter->id,
            'items' => [['property_record_id' => $record->id, 'assignment_id' => $assignment->id, 'found' => false, 'remarks' => 'Not found']],
        ], $preparer);
        $this->assertAudit($count->document, $preparer, 'created');
        $service->submit($count, $preparer);
        $this->assertAudit($count->document, $preparer, 'updated');
        $service->approve($count, '2026-01-03', $approver);
        $this->assertAudit($count->document, $approver, 'updated');
        $this->assertAudit($record, $approver, 'updated');
        $this->assertSame('missing', $record->fresh()->status);
        $this->assertEquals($assignment->id, $record->currentAssignment->id);
        $this->assertSame('50000.00', $record->fresh()->acquisition_cost);
        $this->assertSame('posted', $count->document->fresh()->status);
        $this->assertDatabaseHas('activity_log', ['subject_type' => $record->getMorphClass(), 'subject_id' => $record->id, 'causer_id' => $approver->id]);
        $reversal = $service->reverseAdjustment($count->fresh(), [
            'document_date' => '2026-01-04', 'reason' => 'Item found', 'signatory_id' => $counter->id,
        ], $preparer);
        $this->assertSame('posted', $reversal->status);
        $this->assertSame('issued', $record->fresh()->status);
        $this->assertEquals($assignment->id, $record->currentAssignment->id);
        $this->assertAudit($reversal, $preparer, 'created');
        $this->assertAudit($record, $preparer, 'updated');
    }

    public function test_approver_cannot_be_preparer_even_when_holding_both_roles(): void
    {
        $user = User::factory()->create();
        $user->assignRole(['Property Custodian', 'Approving Authority']);
        $counter = Employee::factory()->create();
        $fund = Fund::factory()->create();
        $record = PropertyRecord::factory()->create(['classification' => 'ppe', 'fund_id' => $fund->id, 'status' => 'available']);
        $assignment = PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $counter->id,
            'office_id' => $counter->office_id, 'assigned_at' => '2025-01-01',
        ]);
        $service = app(PpeCountService::class);
        $count = $service->create([
            'count_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => $counter->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $counter->id,
            'items' => [['property_record_id' => $record->id, 'assignment_id' => $assignment->id, 'found' => true]],
        ], $user);
        $service->submit($count, $user);
        $this->expectException(AuthorizationException::class);
        $service->approve($count, '2026-01-03', $user);
    }

    public function test_approval_rejects_stale_custody(): void
    {
        $preparer = User::factory()->create();
        $preparer->assignRole('Supply Officer');
        $approver = User::factory()->create();
        $approver->assignRole('Approving Authority');
        Employee::factory()->create(['user_id' => $approver->id]);
        $counter = Employee::factory()->create();
        $fund = Fund::factory()->create();
        $record = PropertyRecord::factory()->create(['classification' => 'ppe', 'fund_id' => $fund->id, 'status' => 'available']);
        $assignment = PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $counter->id,
            'office_id' => $counter->office_id, 'assigned_at' => '2025-01-01',
        ]);
        $service = app(PpeCountService::class);
        $count = $service->create([
            'count_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => $counter->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $counter->id,
            'items' => [['property_record_id' => $record->id, 'assignment_id' => $assignment->id, 'found' => false]],
        ], $preparer);
        $service->submit($count, $preparer);
        PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $counter->id,
            'office_id' => $counter->office_id, 'assigned_at' => '2026-01-03',
        ]);
        $this->expectException(ValidationException::class);
        $service->approve($count, '2026-01-04', $approver);
    }

    public function test_documented_surplus_requires_approval_and_reverses_without_deletion(): void
    {
        $preparer = User::factory()->create();
        $preparer->assignRole('Property Custodian');
        $approver = User::factory()->create();
        $approver->assignRole('Approving Authority');
        Employee::factory()->create(['user_id' => $approver->id]);
        $counter = Employee::factory()->create();
        $fund = Fund::factory()->create();
        $item = Item::factory()->create(['category_id' => Category::factory()->create(['type' => 'property'])->id]);
        $service = app(PpeCountService::class);
        $data = [
            'count_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => $counter->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $counter->id,
            'surpluses' => [[
                'item_id' => $item->id, 'custodian_id' => $counter->id, 'acquisition_date' => '2025-01-01',
                'valuation' => '75000.00', 'valuation_basis' => 'Appraisal', 'evidence' => 'Inventory report 123',
            ]],
        ];
        $count = $service->create($data, $preparer);
        $this->assertSame(0, PropertyRecord::count());
        $service->submit($count, $preparer);
        $service->approve($count, '2026-01-03', $approver);
        $surplus = $count->ppeSurpluses()->sole();
        $record = $surplus->propertyRecord;
        $this->assertSame('75000.00', $record->acquisition_cost);
        $this->assertSame('ppe', $record->classification);
        $this->assertNull($record->iar_item_id);
        $this->assertSame('Appraisal', $surplus->valuation_basis);
        $this->assertEquals($counter->id, $record->currentAssignment->employee_id);
        $service->reverseAdjustment($count->fresh(), [
            'document_date' => '2026-01-04', 'reason' => 'Duplicated asset', 'signatory_id' => $counter->id,
        ], $preparer);
        $this->assertSame('reversed', $record->fresh()->status);
        $this->assertDatabaseHas('property_records', ['id' => $record->id]);
    }

    public function test_surplus_without_evidence_is_rejected(): void
    {
        $preparer = User::factory()->create();
        $preparer->assignRole('Property Custodian');
        $counter = Employee::factory()->create();
        $fund = Fund::factory()->create();
        $item = Item::factory()->create(['category_id' => Category::factory()->create(['type' => 'property'])->id]);
        $this->expectException(ValidationException::class);
        app(PpeCountService::class)->create([
            'count_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => $counter->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $counter->id,
            'surpluses' => [[
                'item_id' => $item->id, 'custodian_id' => $counter->id, 'acquisition_date' => '2025-01-01',
                'valuation' => '75000.00', 'valuation_basis' => 'Appraisal',
            ]],
        ], $preparer);
    }

    public function test_adjustment_reversal_is_blocked_by_later_custody(): void
    {
        $preparer = User::factory()->create();
        $preparer->assignRole('Property Custodian');
        $approver = User::factory()->create();
        $approver->assignRole('Approving Authority');
        Employee::factory()->create(['user_id' => $approver->id]);
        $counter = Employee::factory()->create();
        $fund = Fund::factory()->create();
        $record = PropertyRecord::factory()->create(['classification' => 'ppe', 'fund_id' => $fund->id, 'status' => 'issued']);
        $assignment = PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $counter->id,
            'office_id' => $counter->office_id, 'assigned_at' => '2025-01-01',
        ]);
        $service = app(PpeCountService::class);
        $count = $service->create([
            'count_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => $counter->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $counter->id,
            'items' => [['property_record_id' => $record->id, 'assignment_id' => $assignment->id, 'found' => false]],
        ], $preparer);
        $service->submit($count, $preparer);
        $service->approve($count, '2026-01-03', $approver);
        PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $counter->id,
            'office_id' => $counter->office_id, 'assigned_at' => '2026-01-04',
        ]);
        try {
            $service->reverseAdjustment($count->fresh(), [
                'document_date' => '2026-01-05', 'reason' => 'Found', 'signatory_id' => $counter->id,
            ], $preparer);
            $this->fail('A reversal with later custody was allowed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }
        $this->assertSame('missing', $record->fresh()->status);
    }

    private function assertAudit($subject, User $actor, string $event): void
    {
        $activity = Activity::where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->id)
            ->where('causer_type', User::class)->where('causer_id', $actor->id)->where('event', $event)->latest('id')->first();
        $this->assertNotNull($activity);
        $changes = $activity->attribute_changes->toArray();
        $this->assertArrayHasKey('old', $changes);
        $this->assertArrayHasKey('attributes', $changes);
        if ($event === 'updated') {
            $this->assertNotEmpty($changes['old']);
            $this->assertNotEmpty($changes['attributes']);
        }
    }
}
