<?php

namespace Tests\Feature;

use App\Enums\ItemClassification;
use App\Models\Employee;
use App\Models\Iar;
use App\Models\IarItem;
use App\Models\PurchaseOrderItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\SemiExpendableReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SemiExpendableReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_posted_legacy_receipt_is_reconciled_once_with_audited_current_custody(): void
    {
        Setting::create(['key' => 'semi_property_number_format', 'value' => 'SEMI-YEAR-SERIAL']);
        $iar = Iar::factory()->create();
        $line = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $iar->purchase_order_id, 'classification' => ItemClassification::SemiExpendableHigh,
        ]);
        $receipt = IarItem::factory()->create(['iar_id' => $iar->id, 'purchase_order_item_id' => $line->id, 'quantity' => 2]);
        $iar->document->update(['status' => 'posted', 'posted_at' => now(), 'document_date' => '2025-01-01']);
        $custodian = Employee::factory()->create();
        $data = ['document_date' => '2026-01-01', 'custodian_id' => $custodian->id, 'reason' => 'Reconcile posted receipt'];
        $service = app(SemiExpendableReconciliationService::class);
        $document = $service->reconcile($iar, $data, User::factory()->create());

        $this->assertSame('posted', $document->status);
        $this->assertDatabaseHas('property_reconciliations', ['document_id' => $document->id, 'iar_id' => $iar->id]);
        $this->assertSame(['SEMI-2025-0001', 'SEMI-2025-0002'], $receipt->propertyRecords()->orderBy('id')->pluck('property_number')->all());
        $record = $receipt->propertyRecords()->firstOrFail();
        $this->assertEquals($custodian->id, $record->assignments()->sole()->employee_id);
        $this->assertSame('2026-01-01', $record->assignments()->sole()->assigned_at->format('Y-m-d'));
        try {
            $service->reconcile($iar, $data, User::factory()->create());
            $this->fail('A receipt was reconciled twice.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }
        $this->assertSame(2, $receipt->propertyRecords()->count());
    }
}
