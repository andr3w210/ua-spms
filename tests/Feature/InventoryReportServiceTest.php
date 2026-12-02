<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Item;
use App\Models\User;
use App\Services\DocumentReversalService;
use App\Services\InventoryReportService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryReportServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_ledger_and_rsmi_include_fifo_values_and_reversals(): void
    {
        $fund = Fund::factory()->create();
        $item = Item::factory()->create();
        $stock = app(StockService::class);
        $stock->receive(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-01']), $item->id, '2', '10');
        $stock->receive(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-02']), $item->id, '3', '20');
        $issueDocument = Document::factory()->create(['type' => 'RIS', 'fund_id' => $fund->id, 'document_date' => '2026-01-03']);
        $stock->issue($issueDocument, $item->id, '4');
        $issueDocument->update(['status' => 'posted', 'posted_at' => now()]);

        $reports = app(InventoryReportService::class);
        $ledger = $reports->ledger($fund->id, $item->id, '2026-01-02', '2026-01-03');
        $this->assertSame('2.000', $ledger['opening_quantity']);
        $this->assertSame('20.00', $ledger['opening_value']);
        $this->assertSame('1.000', $ledger['closing_quantity']);
        $this->assertSame('20.00', $ledger['closing_value']);
        $rsmi = $reports->rsmi($fund->id, '2026-01-01', '2026-01-03')->first();
        $this->assertSame('4.000', $rsmi['quantity']);
        $this->assertSame('60.00', $rsmi['amount']);

        app(DocumentReversalService::class)->reverse($issueDocument, [
            'document_date' => '2026-01-04', 'reason' => 'Correction', 'signatory_id' => Employee::factory()->create()->id,
        ], User::factory()->create());
        $ledger = $reports->ledger($fund->id, $item->id, '2026-01-01', '2026-01-04');
        $this->assertSame('5.000', $ledger['closing_quantity']);
        $this->assertSame('80.00', $ledger['closing_value']);
        $rsmi = $reports->rsmi($fund->id, '2026-01-01', '2026-01-04')->first();
        $this->assertSame('0.000', $rsmi['quantity']);
        $this->assertSame('0.00', $rsmi['amount']);
    }
}
