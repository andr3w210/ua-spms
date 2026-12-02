<?php

namespace Tests\Feature;

use App\Models\DepreciationEntry;
use App\Models\DepreciationReversal;
use App\Models\AccountabilityRelief;
use App\Models\Disposal;
use App\Models\DisposalItem;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Iar;
use App\Models\IarItem;
use App\Models\Item;
use App\Models\LossReport;
use App\Models\PhysicalCount;
use App\Models\PropertyAssignment;
use App\Models\Ris;
use App\Models\RisItem;
use App\Models\StockAllocation;
use App\Models\StockMovement;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MySqlGuardTest extends TestCase
{
    public function test_mysql_guards_reject_direct_updates_and_deletes(): void
    {
        if (getenv('SPMS_RUN_MYSQL_GUARDS') !== '1') {
            $this->markTestSkipped('Requires an explicitly enabled isolated MySQL database.');
        }
        if (config('database.default') !== 'mysql'
            || ! preg_match('/^ua_spms_test_[a-f0-9]{16}$/', (string) config('database.connections.mysql.database'))) {
            $this->fail('Refusing to run guard test on an unexpected database.');
        }

        DB::beginTransaction();
        try {
            $iar = Iar::factory()->create();
            $iarItem = IarItem::factory()->create(['iar_id' => $iar->id]);
            $ris = Ris::factory()->create();
            $risItem = RisItem::factory()->create(['ris_id' => $ris->id]);
            $receipt = StockMovement::factory()->create();
            $issue = StockMovement::factory()->create();
            $allocation = StockAllocation::factory()->create(['receipt_movement_id' => $receipt->id, 'issue_movement_id' => $issue->id]);
            $count = PhysicalCount::factory()->create();
            $assignment = PropertyAssignment::factory()->create();
            $lossDocument = Document::factory()->create(['type' => 'RLSDDP']);
            $loss = LossReport::create([
                'document_id' => $lossDocument->id, 'property_record_id' => $assignment->property_record_id,
                'property_assignment_id' => $assignment->id, 'incident_type' => 'lost',
                'circumstances' => 'Test', 'evidence_reference' => 'Test', 'status_before' => 'issued',
            ]);
            $reliefDocument = Document::factory()->create(['type' => 'REL']);
            $relief = AccountabilityRelief::create([
                'document_id' => $reliefDocument->id, 'loss_report_id' => $loss->id, 'authority_reference' => 'Test',
            ]);
            $disposal = Disposal::factory()->create();
            $disposalItem = DisposalItem::factory()->create(['disposal_id' => $disposal->id]);
            $inspection = $disposal->inspections()->create(['employee_id' => Employee::factory()->create()->id, 'findings' => 'Test']);
            $wasteDocument = Document::factory()->create(['type' => 'WMR']);
            $waste = $wasteDocument->wasteItems()->create(['item_id' => Item::factory()->create()->id, 'quantity' => '1', 'reason' => 'Test']);
            $depreciationDocument = Document::factory()->create(['type' => 'DEP']);
            $depreciation = DepreciationEntry::factory()->create(['document_id' => $depreciationDocument->id]);
            $reversalDocument = Document::factory()->create(['type' => 'REV']);
            $depreciationReversal = DepreciationReversal::create([
                'depreciation_entry_id' => $depreciation->id, 'document_id' => $reversalDocument->id, 'amount' => '-100.00',
            ]);
            $surplus = $count->ppeSurpluses()->create([
                'item_id' => Item::factory()->create()->id, 'custodian_id' => Employee::factory()->create()->id,
                'acquisition_date' => '2025-01-01', 'valuation' => '50000.00',
                'valuation_basis' => 'Appraisal', 'evidence' => 'Inventory report',
            ]);
            $iar->document->update(['status' => 'posted', 'posted_at' => now()]);
            $ris->document->update(['status' => 'posted', 'posted_at' => now()]);
            $count->document->update(['status' => 'posted', 'posted_at' => now()]);
            $lossDocument->update(['status' => 'posted', 'posted_at' => now()]);
            $reliefDocument->update(['status' => 'posted', 'posted_at' => now()]);
            $disposal->document->update(['status' => 'posted', 'posted_at' => now()]);
            $wasteDocument->update(['status' => 'posted', 'posted_at' => now()]);

            foreach ([
                ['documents', $iar->document_id, ['status' => 'draft']],
                ['iars', $iar->id, ['invoice_number' => 'changed']],
                ['iar_items', $iarItem->id, ['quantity' => 999]],
                ['ris', $ris->id, ['purpose' => 'changed']],
                ['ris_items', $risItem->id, ['quantity_requested' => 999]],
                ['stock_movements', $receipt->id, ['quantity' => 999]],
                ['stock_allocations', $allocation->id, ['quantity' => 999]],
                ['ppe_count_surpluses', $surplus->id, ['valuation' => 999]],
                ['depreciation_entries', $depreciation->id, ['amount' => 999]],
                ['depreciation_reversals', $depreciationReversal->id, ['amount' => 999]],
                ['loss_reports', $loss->id, ['circumstances' => 'changed']],
                ['accountability_reliefs', $relief->id, ['authority_reference' => 'changed']],
                ['disposals', $disposal->id, ['approval_status' => 'draft']],
                ['disposal_items', $disposalItem->id, ['condition' => 'changed']],
                ['disposal_inspections', $inspection->id, ['findings' => 'changed']],
                ['waste_items', $waste->id, ['quantity' => 999]],
            ] as [$table, $id, $attributes]) {
                foreach (['update', 'delete'] as $operation) {
                    try {
                        $query = DB::table($table)->where('id', $id);
                        $operation === 'update' ? $query->update($attributes) : $query->delete();
                        $this->fail("$operation unexpectedly succeeded for $table");
                    } catch (QueryException $exception) {
                        $this->assertSame('45000', $exception->errorInfo[0], "$table $operation");
                    }
                }
            }

            $draft = Document::factory()->create();
            $this->assertSame(1, DB::table('documents')->where('id', $draft->id)->update(['status' => 'submitted']));
        } finally {
            DB::rollBack();
        }
    }
}
