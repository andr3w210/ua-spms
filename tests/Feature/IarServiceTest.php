<?php

namespace Tests\Feature;

use App\Enums\ItemClassification;
use App\Enums\PurchaseOrderStatus;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Iar;
use App\Models\IarItem;
use App\Models\Office;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DocumentReversalService;
use App\Services\IarService;
use App\Services\InventoryReportService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class IarServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_iar_and_lines_require_matching_po_links(): void
    {
        try {
            Iar::factory()->create(['purchase_order_id' => null, 'supplier_id' => Supplier::factory()]);
            $this->fail('An IAR without a PO was created.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('purchase order', $exception->getMessage());
        }
        $iar = Iar::factory()->create();
        try {
            IarItem::factory()->create(['iar_id' => $iar->id, 'purchase_order_item_id' => null]);
            $this->fail('An IAR line without a PO line was created.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('purchase order line', $exception->getMessage());
        }
        $otherLine = PurchaseOrderItem::factory()->create();
        try {
            IarItem::factory()->create(['iar_id' => $iar->id, 'purchase_order_item_id' => $otherLine->id]);
            $this->fail('An IAR line from another PO was created.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('IAR purchase order', $exception->getMessage());
        }
    }

    private function data(PurchaseOrderItem $line, string $quantity): array
    {
        return [
            'document_date' => '2026-12-01',
            'office_id' => Office::factory()->create()->id,
            'responsibility_center_code' => 'RC-01',
            'inspector_id' => Employee::factory()->create()->id,
            'receiver_id' => Employee::factory()->create()->id,
            'items' => [[
                'purchase_order_item_id' => $line->id,
                'new_stock_number' => 'ST-TEST',
                'quantity' => $quantity,
            ]],
        ];
    }

    private function acceptAndPost(Iar $iar): void
    {
        $service = app(IarService::class);
        $actor = User::findOrFail($iar->document->created_by);
        $service->advance($iar, 'for_inspection', $actor);
        $service->advance($iar, 'accepted', $actor);
        $service->post($iar, $actor);
    }

    public function test_partial_delivery_updates_po_and_posts_supply_movements(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $po = PurchaseOrder::factory()->create();
        $line = PurchaseOrderItem::factory()->create(['purchase_order_id' => $po->id, 'quantity' => '5']);
        $service = app(IarService::class);
        $user = User::factory()->create();
        $first = $service->create($po, $this->data($line, '2'), $user);
        $this->acceptAndPost($first);
        $this->assertSame('2.000', $line->fresh()->quantity_received);
        $this->assertSame(PurchaseOrderStatus::PartiallyDelivered, $po->fresh()->status);
        $second = $service->create($po, $this->data($line->fresh(), '3'), $user);
        $this->acceptAndPost($second);
        $this->assertSame('5.000', $line->fresh()->quantity_received);
        $this->assertSame(PurchaseOrderStatus::FullyDelivered, $po->fresh()->status);
        $this->assertSame(2, StockMovement::where('item_id', $line->fresh()->item_id)->count());
    }

    public function test_competing_drafts_cannot_over_receive_at_posting(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $po = PurchaseOrder::factory()->create();
        $line = PurchaseOrderItem::factory()->create(['purchase_order_id' => $po->id, 'quantity' => '5']);
        $service = app(IarService::class);
        $user = User::factory()->create();
        $first = $service->create($po, $this->data($line, '4'), $user);
        $second = $service->create($po, $this->data($line->fresh(), '4'), $user);
        $this->acceptAndPost($first);
        $service->advance($second, 'for_inspection', $user);
        $service->advance($second, 'accepted', $user);
        try {
            $service->post($second, $user);
            $this->fail('An over-receipt was posted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }
        $this->assertSame('4.000', $line->fresh()->quantity_received);
        $this->assertSame('accepted', $second->document->fresh()->status);
        $this->assertSame(1, StockMovement::count());
    }

    public function test_property_delivery_is_recorded_without_supply_movement(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        Setting::create(['key' => 'ppe_property_number_format', 'value' => 'PPE-YEAR-SERIAL']);
        $po = PurchaseOrder::factory()->create();
        $line = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $po->id, 'classification' => ItemClassification::Ppe,
        ]);
        $iar = app(IarService::class)->create($po, $this->data($line, '2'), User::factory()->create());
        $this->acceptAndPost($iar);
        $this->assertSame('2.000', $line->fresh()->quantity_received);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('property_records', 2);
    }

    public function test_receipt_reversal_is_blocked_until_issues_are_reversed(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $po = PurchaseOrder::factory()->create();
        $line = PurchaseOrderItem::factory()->create(['purchase_order_id' => $po->id, 'quantity' => '2']);
        $user = User::factory()->create();
        $this->actingAs($user);
        $iar = app(IarService::class)->create($po, $this->data($line, '2'), $user);
        $this->acceptAndPost($iar);
        $risDocument = Document::factory()->create([
            'type' => 'RIS', 'fund_id' => $po->fund_id, 'document_date' => '2026-12-01',
        ]);
        app(StockService::class)->issue($risDocument, $line->fresh()->item_id, '1');
        $risDocument->update(['status' => 'posted', 'posted_at' => now()]);
        $data = ['document_date' => '2026-12-01', 'reason' => 'Correction', 'signatory_id' => Employee::factory()->create()->id];
        $reversals = app(DocumentReversalService::class);
        try {
            $reversals->reverse($iar->document, $data, $user);
            $this->fail('A receipt with dependent issues was reversed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('document', $exception->errors());
        }
        $reversals->reverse($risDocument, $data, $user);
        $reversal = $reversals->reverse($iar->document, $data, $user);
        $this->assertSame('posted', $iar->document->fresh()->status);
        $this->assertSame($iar->document_id, $reversal->reverses_document_id);
        $this->assertSame('0.000', $line->fresh()->quantity_received);
        $this->assertSame(PurchaseOrderStatus::Imported, $po->fresh()->status);
        $this->assertDatabaseCount('stock_movements', 4);
    }

    public function test_fractional_partial_deliveries_conserve_the_po_value(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $po = PurchaseOrder::factory()->create();
        $line = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $po->id, 'quantity' => '0.015', 'unit_cost' => '1.00', 'total' => '0.02',
        ]);
        $user = User::factory()->create();
        $service = app(IarService::class);
        $iars = [];
        for ($i = 0; $i < 3; $i++) {
            $iar = $service->create($po, $this->data($line->fresh(), '0.005'), $user);
            $this->acceptAndPost($iar);
            $iars[] = $iar;
        }
        $ledger = app(InventoryReportService::class)->ledger($po->fund_id, $line->fresh()->item_id, '2026-12-01', '2026-12-01');
        $this->assertSame('0.02', $ledger['closing_value']);
        $data = ['document_date' => '2026-12-01', 'reason' => 'Correction', 'signatory_id' => Employee::factory()->create()->id];
        try {
            app(DocumentReversalService::class)->reverse($iars[0]->document, $data, $user);
            $this->fail('An earlier partial receipt was reversed before later receipts.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('document', $exception->errors());
        }
        app(DocumentReversalService::class)->reverse($iars[2]->document, $data, $user);
        $ledger = app(InventoryReportService::class)->ledger($po->fund_id, $line->fresh()->item_id, '2026-12-01', '2026-12-01');
        $this->assertSame('0.01', $ledger['closing_value']);
    }
}
