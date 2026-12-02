<?php

namespace Tests\Feature;

use App\Enums\ItemClassification;
use App\Models\Employee;
use App\Models\Iar;
use App\Models\IarItem;
use App\Models\Office;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\DocumentReversalService;
use App\Services\IarService;
use App\Services\SemiExpendableCustodyService;
use App\Services\SemiExpendableReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PpeReceiptCustodyTest extends TestCase
{
    use RefreshDatabase;

    public function test_ppe_receipt_custody_transfer_and_return_are_audited(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        Setting::create(['key' => 'ppe_property_number_format', 'value' => 'PPE-YEAR-SERIAL']);
        $po = PurchaseOrder::factory()->create();
        $line = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $po->id, 'classification' => ItemClassification::Ppe,
            'quantity' => 2, 'unit_cost' => '50000.00',
        ]);
        $receiver = Employee::factory()->create();
        $other = Employee::factory()->create();
        $actor = User::factory()->create();
        $service = app(IarService::class);
        $iar = $service->create($po, [
            'document_date' => '2026-01-02', 'office_id' => $receiver->office_id,
            'responsibility_center_code' => 'RC-01', 'inspector_id' => $receiver->id,
            'receiver_id' => $receiver->id,
            'items' => [['purchase_order_item_id' => $line->id, 'quantity' => '2', 'new_stock_number' => 'PPE-TEST']],
        ], $actor);
        $service->advance($iar, 'for_inspection', $actor);
        $service->advance($iar, 'accepted', $actor);
        $service->post($iar, $actor);
        $records = $iar->items()->firstOrFail()->propertyRecords()->orderBy('id')->get();
        $this->assertSame(['PPE-2026-0001', 'PPE-2026-0002'], $records->pluck('property_number')->all());
        $this->assertSame('50000.00', $records[0]->acquisition_cost);
        $this->assertSame('2026-01-02', $records[0]->acquisition_date->format('Y-m-d'));
        $this->assertEquals($receiver->id, $records[0]->assignments()->sole()->employee_id);
        $this->assertDatabaseCount('stock_movements', 0);

        $custody = app(SemiExpendableCustodyService::class);
        $data = [
            'document_date' => '2026-01-03', 'fund_id' => $po->fund_id, 'office_id' => $other->office_id,
            'responsibility_center_code' => 'RC-01', 'issued_by' => $receiver->id,
            'received_by' => $other->id, 'records' => [$records[0]->id],
        ];
        $custody->post('PAR', $data, $actor);
        $newOffice = Office::factory()->create();
        $data['document_date'] = '2026-01-04';
        $data['issued_by'] = $other->id;
        $data['received_by'] = $other->id;
        $data['office_id'] = $newOffice->id;
        $transfer = $custody->post('PTR', $data, $actor);
        $this->assertDatabaseHas('property_transfers', ['document_id' => $transfer->id, 'property_record_id' => $records[0]->id]);
        $this->assertEquals($newOffice->id, $records[0]->currentAssignment()->firstOrFail()->office_id);
        $data['document_date'] = '2026-01-05';
        $data['received_by'] = $receiver->id;
        $data['office_id'] = $receiver->office_id;
        $custody->post('RRPPE', $data, $actor);
        $this->assertSame('available', $records[0]->fresh()->status);
        $this->assertSame(4, $records[0]->assignments()->count());
        $this->assertDatabaseHas('activity_log', ['subject_type' => $records[0]->getMorphClass(), 'subject_id' => $records[0]->id, 'causer_id' => $actor->id]);
        try {
            app(DocumentReversalService::class)->reverse($iar->document, [
                'document_date' => '2026-01-06', 'reason' => 'Correction', 'signatory_id' => $receiver->id,
            ], $actor);
            $this->fail('A receipt with later custody was reversed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('document', $exception->errors());
        }
    }

    public function test_previously_posted_ppe_receipt_can_be_reconciled_once(): void
    {
        Setting::create(['key' => 'ppe_property_number_format', 'value' => 'PPE-YEAR-SERIAL']);
        $iar = Iar::factory()->create();
        $line = PurchaseOrderItem::factory()->create(['purchase_order_id' => $iar->purchase_order_id, 'classification' => ItemClassification::Ppe]);
        $receipt = IarItem::factory()->create(['iar_id' => $iar->id, 'purchase_order_item_id' => $line->id, 'quantity' => 1]);
        $iar->document->update(['status' => 'posted', 'posted_at' => now(), 'document_date' => '2025-01-01']);
        $custodian = Employee::factory()->create();
        $actor = User::factory()->create();
        $data = ['document_date' => '2026-01-01', 'custodian_id' => $custodian->id, 'reason' => 'Reconcile'];
        $service = app(SemiExpendableReconciliationService::class);
        $document = $service->reconcilePpe($iar, $data, $actor);
        $record = $receipt->propertyRecords()->sole();
        $this->assertSame('PPE-2025-0001', $record->property_number);
        $this->assertEquals($document->id, $record->assignments()->sole()->document_id);
        $this->expectException(ValidationException::class);
        $service->reconcilePpe($iar, $data, $actor);
    }
}
