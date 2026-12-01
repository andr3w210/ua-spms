<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Item;
use App\Models\Office;
use App\Models\Setting;
use App\Models\User;
use App\Services\RisService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RisServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_issue_records_shortfall_and_fifo_allocations(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $fund = Fund::factory()->create();
        $item = Item::factory()->create();
        $employee = Employee::factory()->create();
        $stock = app(StockService::class);
        $receipt1 = $stock->receive(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-01']), $item->id, '2', '10');
        $receipt2 = $stock->receive(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-02']), $item->id, '3', '20');
        $service = app(RisService::class);
        $ris = $service->create([
            'document_date' => '2026-01-03', 'fund_id' => $fund->id, 'office_id' => Office::factory()->create()->id,
            'responsibility_center_code' => 'RC-01', 'purpose' => 'Office use',
            'requested_by' => $employee->id, 'approved_by' => $employee->id,
            'issued_by' => $employee->id, 'received_by' => $employee->id,
            'items' => [['item_id' => $item->id, 'quantity_requested' => '5']],
        ], User::factory()->create());
        $service->advance($ris, 'submitted');
        $service->advance($ris, 'approved');
        $line = $ris->items()->firstOrFail();
        $service->issue($ris, [$line->id => '4']);

        $this->assertSame('posted', $ris->document->fresh()->status);
        $this->assertEquals(5, $line->fresh()->quantity_requested);
        $this->assertEquals(4, $line->fresh()->quantity_issued);
        $issue = $ris->document->stockMovements()->firstOrFail();
        $this->assertDatabaseHas('stock_allocations', ['receipt_movement_id' => $receipt1->id, 'issue_movement_id' => $issue->id, 'quantity' => 2]);
        $this->assertDatabaseHas('stock_allocations', ['receipt_movement_id' => $receipt2->id, 'issue_movement_id' => $issue->id, 'quantity' => 2]);
    }

    public function test_issue_without_sufficient_stock_rolls_back(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        $fund = Fund::factory()->create();
        $item = Item::factory()->create();
        $employee = Employee::factory()->create();
        $service = app(RisService::class);
        $ris = $service->create([
            'document_date' => '2026-01-03', 'fund_id' => $fund->id, 'office_id' => Office::factory()->create()->id,
            'responsibility_center_code' => 'RC-01', 'purpose' => 'Office use',
            'requested_by' => $employee->id, 'approved_by' => $employee->id,
            'issued_by' => $employee->id, 'received_by' => $employee->id,
            'items' => [['item_id' => $item->id, 'quantity_requested' => '5']],
        ], User::factory()->create());
        $service->advance($ris, 'submitted');
        $service->advance($ris, 'approved');
        $line = $ris->items()->firstOrFail();
        try {
            $service->issue($ris, [$line->id => '1']);
            $this->fail('An issue without stock was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }
        $this->assertEquals(0, $line->fresh()->quantity_issued);
        $this->assertSame('approved', $ris->document->fresh()->status);
        $this->assertDatabaseCount('stock_movements', 0);
    }
}
