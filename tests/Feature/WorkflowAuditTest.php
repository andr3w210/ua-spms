<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\AccountabilityRelief;
use App\Models\ChartOfAccount;
use App\Models\Document;
use App\Models\DocumentSignatory;
use App\Models\Disposal;
use App\Models\DisposalInspection;
use App\Models\DisposalItem;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Iar;
use App\Models\Item;
use App\Models\LossReport;
use App\Models\PhysicalCount;
use App\Models\PoImport;
use App\Models\PropertyAssignment;
use App\Models\PropertyPhysicalCountItem;
use App\Models\PropertyRecord;
use App\Models\Ris;
use App\Models\StockAllocation;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\WasteItem;
use App\Services\DocumentReversalService;
use App\Services\DisposalService;
use App\Services\IarService;
use App\Services\LossReportService;
use App\Services\PhysicalCountService;
use App\Services\PurchaseOrderService;
use App\Services\RisService;
use App\Services\SemiExpendableCountService;
use App\Services\SemiExpendableCustodyService;
use App\Services\StockService;
use App\Services\WasteService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class WorkflowAuditTest extends TestCase
{
    use RefreshDatabase;

    private function audited(User $actor, string $subject, string $event, callable $operation, array $also = []): mixed
    {
        $lastId = (int) Activity::max('id');
        $result = $operation();
        $activity = Activity::where('id', '>', $lastId)->where('subject_type', $subject)
            ->where('event', $event)->where('causer_type', User::class)->where('causer_id', $actor->id)->first();
        $this->assertNotNull($activity, "Missing $event audit for $subject");
        $changes = $activity->attribute_changes->toArray();
        $this->assertArrayHasKey('old', $changes);
        $this->assertArrayHasKey('attributes', $changes);
        if ($event === 'updated') {
            $this->assertNotEmpty($changes['old']);
            $this->assertNotEmpty($changes['attributes']);
        } else {
            $this->assertNull($changes['old']);
            $this->assertNotEmpty($changes['attributes']);
        }
        foreach ($also as [$additionalSubject, $additionalEvent]) {
            $this->assertTrue(Activity::where('id', '>', $lastId)->where('subject_type', $additionalSubject)
                ->where('event', $additionalEvent)->where('causer_type', User::class)->where('causer_id', $actor->id)->exists(),
                "Missing $additionalEvent audit for $additionalSubject");
        }
        foreach (Activity::where('id', '>', $lastId)->get() as $entry) {
            $this->assertSame($actor->id, $entry->causer_id);
            $this->assertSame(User::class, $entry->causer_type);
            $this->assertArrayHasKey('old', $entry->attribute_changes->toArray());
            $this->assertArrayHasKey('attributes', $entry->attribute_changes->toArray());
        }

        return $result;
    }

    private function stageSevenActor(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        Employee::factory()->create(['user_id' => $user->id]);

        return $user;
    }

    private function stageSevenProperty(Employee $custodian, string $status = 'issued'): PropertyRecord
    {
        $record = PropertyRecord::factory()->create(['classification' => 'ppe', 'status' => $status, 'acquisition_date' => '2025-01-01']);
        $source = Document::factory()->create([
            'fund_id' => $record->fund_id, 'document_date' => '2025-01-01', 'responsibility_center_code' => 'RC-01',
        ]);
        PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'document_id' => $source->id, 'employee_id' => $custodian->id,
            'office_id' => $source->office_id, 'assigned_at' => '2025-01-01',
        ]);
        $source->update(['status' => 'posted', 'posted_at' => now()]);

        return $record;
    }

    public function test_workflow_actions_write_user_attributed_before_and_after_audit_rows(): void
    {
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $officer = User::factory()->create();
        $officer->assignRole('Supply Officer');
        $approver = User::factory()->create();
        $approver->assignRole('Approving Authority');
        $receiver = Employee::factory()->create(['user_id' => $officer->id]);
        $approverEmployee = Employee::factory()->create(['user_id' => $approver->id]);
        $fund = Fund::factory()->create();
        $category = Category::factory()->create();
        $account = ChartOfAccount::factory()->create();
        $unit = Unit::factory()->create();
        $content = 'purchase order original';
        Storage::disk('local')->put('preview/a.csv', $content);
        $po = $this->audited($officer, PoImport::class, 'created', fn () => app(PurchaseOrderService::class)->confirm([
            'po_number' => 'AUDIT-PO-001', 'po_date' => '2026-01-01', 'mode_of_procurement' => 'Bidding',
            'fund_id' => $fund->id, 'office_id' => $receiver->office_id, 'signatory_id' => $receiver->id,
            'responsibility_center_code' => 'RC-01', 'new_supplier' => 'Audit Supplier',
            'items' => [[
                'description' => 'Audit supply', 'unit_id' => $unit->id, 'category_id' => $category->id,
                'chart_of_account_id' => $account->id, 'quantity' => '2', 'unit_cost' => '10',
                'total' => '20', 'classification' => 'supply',
            ]],
        ], ['source' => 'upload', 'path' => 'preview/a.csv', 'name' => 'a.csv', 'sha256' => hash('sha256', $content)], $officer));
        $line = $po->items()->firstOrFail();
        $iars = app(IarService::class);
        $iar = $this->audited($officer, Document::class, 'created', fn () => $iars->create($po, [
            'document_date' => '2026-01-02', 'office_id' => $receiver->office_id, 'responsibility_center_code' => 'RC-01',
            'inspector_id' => $receiver->id, 'receiver_id' => $receiver->id,
            'items' => [['purchase_order_item_id' => $line->id, 'quantity' => '2', 'new_stock_number' => 'AUDIT-STOCK']],
        ], $officer), [[Iar::class, 'created']]);
        foreach (['for_inspection', 'accepted'] as $status) {
            $this->audited($officer, Document::class, 'updated', fn () => $iars->advance($iar, $status, $officer));
        }
        $this->audited($officer, StockMovement::class, 'created', fn () => $iars->post($iar, $officer), [[Document::class, 'updated']]);
        $risService = app(RisService::class);
        $ris = $this->audited($officer, Document::class, 'created', fn () => $risService->create([
            'document_date' => '2026-01-03', 'fund_id' => $fund->id, 'office_id' => $receiver->office_id,
            'responsibility_center_code' => 'RC-01', 'purpose' => 'Audit test', 'requested_by' => $receiver->id,
            'approved_by' => $approverEmployee->id, 'issued_by' => $receiver->id, 'received_by' => $receiver->id,
            'items' => [['item_id' => $line->fresh()->item_id, 'quantity_requested' => '1']],
        ], $officer), [[Ris::class, 'created']]);
        $this->audited($officer, Document::class, 'updated', fn () => $risService->advance($ris, 'submitted', $officer));
        $this->audited($approver, Document::class, 'updated', fn () => $risService->advance($ris, 'approved', $approver));
        $this->audited($officer, StockAllocation::class, 'created', fn () => $risService->issue($ris, [$ris->items()->firstOrFail()->id => '1'], $officer), [[StockMovement::class, 'created'], [Document::class, 'updated']]);
        $this->audited($officer, StockMovement::class, 'created', fn () => app(DocumentReversalService::class)->reverse($ris->document->fresh(), [
            'document_date' => '2026-01-04', 'reason' => 'Correction', 'signatory_id' => $receiver->id,
        ], $officer), [[Document::class, 'created'], [Document::class, 'updated']]);
        $physicalCounts = app(PhysicalCountService::class);
        $inventoryCount = $this->audited($officer, Document::class, 'created', fn () => $physicalCounts->create([
            'count_date' => '2026-01-05', 'fund_id' => $fund->id, 'office_id' => $receiver->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $receiver->id, 'approved_by' => $receiver->id,
            'items' => [['item_id' => $line->fresh()->item_id, 'counted_quantity' => '1']],
        ], $officer), [[PhysicalCount::class, 'created']]);
        $this->audited($officer, Document::class, 'updated', fn () => $physicalCounts->submit($inventoryCount, $officer));
        $this->audited($officer, StockMovement::class, 'created', fn () => $physicalCounts->approve($inventoryCount, '2026-01-05', $officer));
        $this->audited($officer, StockMovement::class, 'created', fn () => app(DocumentReversalService::class)->reverse($inventoryCount->fresh()->adjustmentDocument, [
            'document_date' => '2026-01-06', 'reason' => 'Correction', 'signatory_id' => $receiver->id,
        ], $officer), [[Document::class, 'updated']]);

        $propertyFund = Fund::factory()->create();
        $recipient = Employee::factory()->create();
        $property = PropertyRecord::factory()->create(['fund_id' => $propertyFund->id, 'classification' => 'semi_expendable_low', 'status' => 'available']);
        PropertyAssignment::factory()->create(['property_record_id' => $property->id, 'employee_id' => $receiver->id, 'office_id' => $receiver->office_id, 'assigned_at' => '2026-01-01']);
        $custody = $this->audited($officer, PropertyAssignment::class, 'created', fn () => app(SemiExpendableCustodyService::class)->post('ICS', [
            'document_date' => '2026-01-05', 'fund_id' => $propertyFund->id, 'office_id' => $recipient->office_id,
            'responsibility_center_code' => 'RC-01', 'issued_by' => $receiver->id, 'received_by' => $recipient->id, 'records' => [$property->id],
        ], $officer), [[PropertyRecord::class, 'updated'], [Document::class, 'updated']]);
        $this->audited($officer, PropertyAssignment::class, 'created', fn () => app(SemiExpendableCustodyService::class)->reverse($custody, [
            'document_date' => '2026-01-06', 'reason' => 'Correction', 'signatory_id' => $receiver->id,
        ], $officer), [[PropertyRecord::class, 'updated'], [Document::class, 'updated']]);
        $assignment = $property->assignments()->latest('id')->firstOrFail();
        $count = $this->audited($officer, Document::class, 'created', fn () => app(SemiExpendableCountService::class)->post([
            'count_date' => '2026-01-07', 'fund_id' => $propertyFund->id, 'office_id' => $receiver->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $receiver->id,
            'items' => [['property_record_id' => $property->id, 'assignment_id' => $assignment->id, 'found' => '0']],
        ], $officer), [[PhysicalCount::class, 'created'], [PropertyPhysicalCountItem::class, 'created'], [Document::class, 'updated']]);
        $this->audited($officer, Document::class, 'created', fn () => app(SemiExpendableCountService::class)->reverse($count, [
            'document_date' => '2026-01-08', 'reason' => 'Correction', 'signatory_id' => $receiver->id,
        ], $officer));
    }

    public function test_stage_seven_loss_relief_disposal_and_wmr_actions_are_audited(): void
    {
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
        $preparer = $this->stageSevenActor('Supply Officer');
        $reviewer = $this->stageSevenActor('Property Custodian');
        $approver = $this->stageSevenActor('Approving Authority');
        $admin = $this->stageSevenActor('Admin');
        $employee = $preparer->employee;

        $record = $this->stageSevenProperty($employee);
        $lossService = app(LossReportService::class);
        $loss = $this->audited($preparer, LossReport::class, 'created', fn () => $lossService->create([
            'property_record_id' => $record->id, 'document_date' => '2025-02-01', 'incident_type' => 'lost',
            'circumstances' => 'Reported missing', 'evidence_reference' => 'Incident report 7',
        ], $preparer), [[Document::class, 'created']]);
        $this->audited($preparer, Document::class, 'updated', fn () => $lossService->submit($loss, $preparer));
        $this->audited($approver, PropertyRecord::class, 'updated', fn () => $lossService->approve($loss, '2025-02-02', $approver), [
            [LossReport::class, 'updated'], [PropertyAssignment::class, 'created'], [Document::class, 'updated'],
        ]);
        $relief = $this->audited($admin, AccountabilityRelief::class, 'created', fn () => $lossService->recordRelief($loss, [
            'document_date' => '2025-02-03', 'authority_reference' => 'Authority 7',
        ], $admin), [[Document::class, 'created'], [Document::class, 'updated']]);
        $this->audited($admin, Document::class, 'updated', fn () => $lossService->reverseRelief($loss, [
            'document_date' => '2025-02-04', 'reason' => 'Incorrect reference',
        ], $admin), [[Document::class, 'created']]);
        $this->audited($preparer, Document::class, 'updated', fn () => $lossService->reverse($loss, [
            'document_date' => '2025-02-05', 'reason' => 'Item recovered',
        ], $preparer), [[Document::class, 'created'], [PropertyRecord::class, 'updated'], [PropertyAssignment::class, 'created']]);

        $committee = Employee::factory()->count(2)->create();
        $disposalService = app(DisposalService::class);
        $disposal = $this->audited($preparer, Disposal::class, 'created', fn () => $disposalService->create([
            'document_date' => '2025-03-01', 'mode' => 'destruction', 'mode_details' => 'Unserviceable asset',
            'items' => [['property_record_id' => $record->id, 'condition' => 'Unserviceable', 'appraised_value' => '0.00']],
            'committee' => $committee->modelKeys(), 'findings' => 'Not repairable',
        ], $preparer), [[Document::class, 'created'], [DisposalItem::class, 'created'], [DisposalInspection::class, 'created']]);
        $this->audited($preparer, Document::class, 'updated', fn () => $disposalService->submit($disposal, $preparer), [[Disposal::class, 'updated']]);
        $this->audited($reviewer, Disposal::class, 'updated', fn () => $disposalService->review($disposal, $reviewer), [[Document::class, 'updated']]);
        $this->audited($approver, PropertyRecord::class, 'updated', fn () => $disposalService->approve($disposal, '2025-03-02', $approver), [
            [Document::class, 'updated'], [PropertyAssignment::class, 'created'],
        ]);
        $this->audited($preparer, Document::class, 'updated', fn () => $disposalService->reverse($disposal, [
            'document_date' => '2025-03-03', 'reason' => 'Incorrect disposal report',
        ], $preparer), [[Document::class, 'created'], [PropertyRecord::class, 'updated'], [PropertyAssignment::class, 'created']]);

        $fund = Fund::factory()->create();
        $item = Item::factory()->create(['category_id' => Category::factory()->create(['type' => 'supplies'])->id]);
        $receipt = Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2025-01-01']);
        app(\Spatie\Activitylog\Support\CauserResolver::class)->withCauser($preparer,
            fn () => app(StockService::class)->receive($receipt, $item->id, '3', '10.00'));
        $receipt->update(['status' => 'posted', 'posted_at' => now()]);
        $wasteService = app(WasteService::class);
        $waste = $this->audited($preparer, Document::class, 'created', fn () => $wasteService->create([
            'document_date' => '2025-04-01', 'fund_id' => $fund->id, 'office_id' => $receipt->office_id,
            'responsibility_center_code' => 'RC-01',
            'items' => [['item_id' => $item->id, 'quantity' => '1', 'reason' => 'Unserviceable stock']],
        ], $preparer), [[WasteItem::class, 'created']]);
        $this->audited($preparer, Document::class, 'updated', fn () => $wasteService->submit($waste, $preparer));
        $this->audited($approver, StockMovement::class, 'created', fn () => $wasteService->approve($waste, $approver), [
            [StockAllocation::class, 'created'], [DocumentSignatory::class, 'created'], [Document::class, 'updated'],
        ]);
        $this->audited($preparer, StockMovement::class, 'created', fn () => $wasteService->reverse($waste->fresh(), [
            'document_date' => '2025-04-02', 'reason' => 'Wrong quantity',
        ], $preparer), [[Document::class, 'created'], [Document::class, 'updated']]);

        $this->assertNotNull($relief->fresh());
    }
}
