<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Item;
use App\Models\Office;
use App\Models\Setting;
use App\Models\User;
use App\Services\DocumentReversalService;
use App\Services\InventoryReportService;
use App\Services\PhysicalCountService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PhysicalCountServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function data(Fund $fund, Item $item, string $counted): array
    {
        $employee = Employee::factory()->create();

        return [
            'count_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => Office::factory()->create()->id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $employee->id, 'approved_by' => $employee->id,
            'items' => [['item_id' => $item->id, 'counted_quantity' => $counted]],
        ];
    }

    public function test_approved_shortage_creates_fifo_adjustment(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $fund = Fund::factory()->create();
        $item = Item::factory()->create();
        $receipt = app(StockService::class)->receive(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-01']), $item->id, '5', '10');
        $user = User::factory()->create();
        $service = app(PhysicalCountService::class);
        $count = $service->create($this->data($fund, $item, '3'), $user);
        $service->submit($count, User::findOrFail($count->document->created_by));
        $service->approve($count, '2026-01-02', $user);

        $this->assertSame('posted', $count->document->fresh()->status);
        $adjustment = Document::findOrFail($count->fresh()->adjustment_document_id);
        $movement = $adjustment->stockMovements()->firstOrFail();
        $this->assertEquals(-2, $movement->quantity);
        $this->assertDatabaseHas('stock_allocations', ['receipt_movement_id' => $receipt->id, 'issue_movement_id' => $movement->id, 'amount' => 20]);
    }

    public function test_surplus_requires_a_documented_unit_cost(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $fund = Fund::factory()->create();
        $item = Item::factory()->create();
        $user = User::factory()->create();
        $service = app(PhysicalCountService::class);
        $data = $this->data($fund, $item, '2');
        try {
            $service->create($data, $user);
            $this->fail('Undocumented surplus was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items.0.adjustment_unit_cost', $exception->errors());
        }
        $data['items'][0]['adjustment_unit_cost'] = '12.50';
        $data['items'][0]['valuation_basis'] = 'Approved count valuation';
        $count = $service->create($data, $user);
        $service->submit($count, User::findOrFail($count->document->created_by));
        $service->approve($count, '2026-01-02', $user);
        $movement = Document::findOrFail($count->fresh()->adjustment_document_id)->stockMovements()->firstOrFail();
        $this->assertEquals(2, $movement->quantity);
        $this->assertEquals(12.5, $movement->unit_cost);
    }

    public function test_stock_changes_after_count_block_approval(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $fund = Fund::factory()->create();
        $item = Item::factory()->create();
        $user = User::factory()->create();
        $stock = app(StockService::class);
        $stock->receive(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-01']), $item->id, '5', '10');
        $service = app(PhysicalCountService::class);
        $count = $service->create($this->data($fund, $item, '4'), $user);
        $service->submit($count, User::findOrFail($count->document->created_by));
        $stock->issue(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-02']), $item->id, '1');
        try {
            $service->approve($count, '2026-01-02', $user);
            $this->fail('A stale count was approved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }
        $this->assertSame('submitted', $count->document->fresh()->status);
        $this->assertNull($count->fresh()->adjustment_document_id);
    }

    public function test_approved_adjustment_can_be_reversed(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $fund = Fund::factory()->create();
        $item = Item::factory()->create();
        $user = User::factory()->create();
        app(StockService::class)->receive(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-01']), $item->id, '5', '10');
        $service = app(PhysicalCountService::class);
        $count = $service->create($this->data($fund, $item, '3'), $user);
        $service->submit($count, User::findOrFail($count->document->created_by));
        $service->approve($count, '2026-01-02', $user);
        $adjustment = Document::findOrFail($count->fresh()->adjustment_document_id);
        $reversal = app(DocumentReversalService::class)->reverse($adjustment, [
            'document_date' => '2026-01-03', 'reason' => 'Correction', 'signatory_id' => Employee::factory()->create()->id,
        ], $user);
        $this->assertSame($adjustment->id, $reversal->reverses_document_id);
        $ledger = app(InventoryReportService::class)->ledger($fund->id, $item->id, '2026-01-01', '2026-01-03');
        $this->assertSame('5.000', $ledger['closing_quantity']);
        $this->assertSame('50.00', $ledger['closing_value']);
    }
}
