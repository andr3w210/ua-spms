<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Item;
use App\Models\PropertyAssignment;
use App\Models\PropertyRecord;
use App\Models\User;
use App\Services\DisposalService;
use App\Services\LossReportService;
use App\Services\PpeCountService;
use App\Services\DepreciationService;
use App\Services\SemiExpendableCustodyService;
use App\Services\StockService;
use App\Services\WasteService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Support\CauserResolver;
use Tests\TestCase;

class DisposalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
    }

    private function actor(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        Employee::factory()->create(['user_id' => $user->id]);

        return $user;
    }

    private function property(string $status = 'issued'): PropertyRecord
    {
        $record = PropertyRecord::factory()->create(['status' => $status, 'acquisition_date' => '2025-01-01']);
        $document = Document::factory()->create(['fund_id' => $record->fund_id, 'document_date' => '2025-01-01']);
        PropertyAssignment::factory()->create(['property_record_id' => $record->id, 'document_id' => $document->id,
            'office_id' => $document->office_id, 'assigned_at' => '2025-01-01']);
        $document->update(['status' => 'posted', 'posted_at' => now()]);

        return $record;
    }

    public function test_loss_ends_operational_custody_and_reversal_restores_it(): void
    {
        $preparer = $this->actor('Property Custodian');
        $approver = $this->actor('Approving Authority');
        $record = $this->property();
        $service = app(LossReportService::class);
        $report = $service->create([
            'property_record_id' => $record->id, 'document_date' => '2025-02-01', 'incident_type' => 'stolen',
            'circumstances' => 'Reported theft', 'evidence_reference' => 'Police report 123',
        ], $preparer);
        $service->submit($report, $preparer);
        $service->approve($report, '2025-02-02', $approver);
        $record->refresh();
        $this->assertSame('lost', $record->status);
        $this->assertSame('ended', $record->currentAssignment->custody_state);
        $this->assertSame($report->assignment->employee_id, $record->currentAssignment->employee_id);
        $this->assertNull($report->activeRelief);
        $this->assertDatabaseHas('activity_log', ['subject_type' => PropertyRecord::class, 'subject_id' => $record->id, 'causer_id' => $approver->id]);
        $service->reverse($report, ['document_date' => '2025-02-03', 'reason' => 'Found'], $preparer);
        $this->assertSame('issued', $record->fresh()->status);
        $this->assertSame('active', $record->fresh()->currentAssignment->custody_state);
    }

    public function test_loss_report_approval_requires_approving_authority_and_a_different_user(): void
    {
        $preparer = $this->actor('Property Custodian');
        $preparer->assignRole('Approving Authority');
        $supplyOfficer = $this->actor('Supply Officer');
        $approver = $this->actor('Approving Authority');
        $record = $this->property();
        $service = app(LossReportService::class);
        $report = $service->create([
            'property_record_id' => $record->id, 'document_date' => '2025-02-01', 'incident_type' => 'lost',
            'circumstances' => 'Reported missing', 'evidence_reference' => 'Incident report 8',
        ], $preparer);
        $service->submit($report, $preparer);

        try {
            $service->approve($report, '2025-02-02', $supplyOfficer);
            $this->fail('Only an Approving Authority may approve a loss report.');
        } catch (AuthorizationException) {
            $this->assertSame('submitted', $report->document->fresh()->status);
        }

        try {
            $service->approve($report, '2025-02-02', $preparer);
            $this->fail('The preparer cannot approve their own loss report.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
            $this->assertSame('submitted', $report->document->fresh()->status);
        }

        $service->approve($report, '2025-02-02', $approver);
        $this->assertSame('posted', $report->document->fresh()->status);
        $this->assertSame($approver->employee->id, $report->document->fresh()->signatories()->where('role', 'approved_by')->value('employee_id'));
    }

    public function test_disposal_requires_three_distinct_users_and_is_reversible(): void
    {
        $preparer = $this->actor('Property Custodian');
        $preparer->assignRole('Approving Authority');
        $reviewer = $this->actor('Supply Officer');
        $approver = $this->actor('Approving Authority');
        $record = $this->property();
        $committee = Employee::factory()->count(2)->create();
        $service = app(DisposalService::class);
        $disposal = $service->create([
            'document_date' => '2025-02-01', 'mode' => 'destruction', 'mode_details' => 'Destruction certificate',
            'items' => [['property_record_id' => $record->id, 'condition' => 'Unserviceable', 'appraised_value' => '100.00']],
            'committee' => $committee->modelKeys(), 'findings' => 'Beyond economical repair',
        ], $preparer);
        $service->submit($disposal, $preparer);
        try {
            $service->review($disposal, $preparer);
            $this->fail('Preparer must not review.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
        $service->review($disposal, $reviewer);
        try {
            $service->approve($disposal, '2025-02-02', $preparer);
            $this->fail('Preparer must not approve.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
        $service->approve($disposal, '2025-02-02', $approver);
        $this->assertSame('disposed', $record->fresh()->status);
        $this->assertSame('ended', $record->fresh()->currentAssignment->custody_state);
        $this->assertTrue(app(PpeCountService::class)->records($record->fund_id, $record->currentAssignment->office_id)->isEmpty());
        $this->assertSame(0, app(DepreciationService::class)->postThrough(CarbonImmutable::parse('2025-01-01'), $reviewer)['posted']);
        $custodian = $record->assignments()->oldest('id')->firstOrFail()->employee;
        $other = Employee::factory()->create();
        try {
            app(SemiExpendableCustodyService::class)->post('PTR', [
                'document_date' => '2025-02-03', 'fund_id' => $record->fund_id, 'office_id' => $other->office_id,
                'responsibility_center_code' => 'RC-01', 'issued_by' => $custodian->id,
                'received_by' => $other->id, 'records' => [$record->id],
            ], $preparer);
            $this->fail('Disposed property must not be transferred.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('records', $exception->errors());
        }
        $this->assertSame('50000.00', $disposal->items()->sole()->carrying_amount);
        $service->reverse($disposal, ['document_date' => '2025-02-03', 'reason' => 'Incorrect report'], $preparer);
        $this->assertSame('issued', $record->fresh()->status);
    }

    public function test_wmr_issues_inventory_with_fifo_and_reverses(): void
    {
        $preparer = $this->actor('Supply Officer');
        $approver = $this->actor('Approving Authority');
        $fund = Fund::factory()->create();
        $item = Item::factory()->create(['category_id' => Category::factory()->create(['type' => 'supplies'])->id]);
        $receipt = Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2025-01-01']);
        app(CauserResolver::class)->withCauser($preparer, fn () => app(StockService::class)->receive($receipt, $item->id, '3', '10.00'));
        $receipt->update(['status' => 'posted', 'posted_at' => now()]);
        $service = app(WasteService::class);
        $document = $service->create([
            'document_date' => '2025-02-01', 'fund_id' => $fund->id, 'office_id' => $receipt->office_id,
            'responsibility_center_code' => 'RC-01', 'items' => [['item_id' => $item->id, 'quantity' => '2', 'reason' => 'Unserviceable']],
        ], $preparer);
        $service->submit($document, $preparer);
        $service->approve($document, $approver);
        $this->assertSame('-2.000', number_format((float) $document->stockMovements()->sole()->quantity, 3, '.', ''));
        $this->assertSame('20.00', number_format((float) $document->stockMovements()->sole()->issueAllocations()->sum('amount'), 2, '.', ''));
        $reversal = $service->reverse($document->fresh(), ['document_date' => '2025-02-02', 'reason' => 'Correction'], $preparer);
        $this->assertSame('2.000', number_format((float) $reversal->stockMovements()->sole()->quantity, 3, '.', ''));
    }

    public function test_damaged_property_keeps_custody_and_separately_recorded_relief_is_reversible(): void
    {
        $preparer = $this->actor('Property Custodian');
        $approver = $this->actor('Approving Authority');
        $admin = $this->actor('Admin');
        $record = $this->property();
        $assignment = $record->currentAssignment;
        $service = app(LossReportService::class);
        $report = $service->create([
            'property_record_id' => $record->id, 'document_date' => '2025-02-01', 'incident_type' => 'damaged',
            'circumstances' => 'Damage detected', 'evidence_reference' => 'Affidavit 1',
        ], $preparer);
        $service->submit($report, $preparer);
        $service->approve($report, '2025-02-02', $approver);
        $this->assertSame('damaged', $record->fresh()->status);
        $this->assertSame($assignment->id, $record->fresh()->currentAssignment->id);
        $this->assertCount(1, app(PpeCountService::class)->records($record->fund_id, $assignment->office_id));
        $service->reverse($report, ['document_date' => '2025-02-03', 'reason' => 'Correct'], $preparer);
        $loss = $service->create([
            'property_record_id' => $record->id, 'document_date' => '2025-02-04', 'incident_type' => 'lost',
            'circumstances' => 'Missing item', 'evidence_reference' => 'Affidavit 2',
        ], $preparer);
        $service->submit($loss, $preparer);
        $service->approve($loss, '2025-02-05', $approver);
        $service->recordRelief($loss, ['document_date' => '2025-02-06', 'authority_reference' => 'Authority 123'], $admin);
        $this->assertNotNull($loss->fresh()->activeRelief);
        $service->reverseRelief($loss, ['document_date' => '2025-02-07', 'reason' => 'Wrong reference'], $admin);
        $this->assertNull($loss->fresh()->activeRelief);
        $service->recordRelief($loss, ['document_date' => '2025-02-08', 'authority_reference' => 'Authority 456'], $admin);
        $this->assertSame('Authority 456', $loss->fresh()->activeRelief->authority_reference);
    }

    public function test_screens_and_mutating_actions_respect_roles(): void
    {
        $auditor = $this->actor('Auditor');
        $this->actingAs($auditor)->get(route('disposal.index'))->assertOk()->assertDontSee('Prepare IIRUP');
        foreach (['disposal.loss.create', 'disposal.iirup.create', 'disposal.waste.create'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->post(route('disposal.loss.store'), [])->assertForbidden();
        $officer = $this->actor('Supply Officer');
        $this->actingAs($officer)->get(route('disposal.loss.create'))->assertOk();
        $this->get(route('disposal.iirup.create'))->assertOk();
        $this->get(route('disposal.waste.create'))->assertOk();
        $record = $this->property();
        $response = $this->post(route('disposal.loss.store'), [
            'property_record_id' => $record->id, 'document_date' => '2025-02-01',
            'incident_type' => 'lost', 'circumstances' => 'Missing', 'evidence_reference' => 'Affidavit',
        ]);
        $response->assertRedirect()->assertSessionHasNoErrors();
        $this->get($response->headers->get('Location'))->assertOk()->assertSee($record->property_number);
    }
}
