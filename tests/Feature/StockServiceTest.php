<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Fund;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_issue_allocates_oldest_lots_first(): void
    {
        $fund = Fund::factory()->create();
        $item = Item::factory()->create();
        $service = app(StockService::class);
        $first = $service->receive(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-01']), $item->id, '2', '10.00');
        $second = $service->receive(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-02']), $item->id, '3', '20.00');
        $issue = $service->issue(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-03']), $item->id, '4');

        $this->assertDatabaseHas('stock_allocations', ['receipt_movement_id' => $first->id, 'issue_movement_id' => $issue->id, 'quantity' => 2, 'amount' => 20]);
        $this->assertDatabaseHas('stock_allocations', ['receipt_movement_id' => $second->id, 'issue_movement_id' => $issue->id, 'quantity' => 2, 'amount' => 40]);
        $this->assertEquals(-4, $issue->quantity);
    }

    public function test_stock_changes_require_an_auditable_user(): void
    {
        auth()->logout();
        $document = Document::factory()->create();
        $item = Item::factory()->create();
        $this->expectException(LogicException::class);
        app(StockService::class)->receive($document, $item->id, '1', '10');
    }

    public function test_over_issue_and_backdating_fail_without_movements(): void
    {
        $fund = Fund::factory()->create();
        $item = Item::factory()->create();
        $service = app(StockService::class);
        $service->receive(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-02']), $item->id, '2', '10');
        $issueDocument = Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-03']);
        try {
            $service->issue($issueDocument, $item->id, '2.001');
            $this->fail('An over-issue was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }
        try {
            $service->receive(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-01']), $item->id, '1', '10');
            $this->fail('A conflicting backdated receipt was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('document_date', $exception->errors());
        }
        $this->assertSame(1, StockMovement::where('item_id', $item->id)->count());
    }

    public function test_fractional_issues_conserve_the_receipt_value(): void
    {
        $fund = Fund::factory()->create();
        $item = Item::factory()->create();
        $service = app(StockService::class);
        $receipt = $service->receive(Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-01']), $item->id, '0.010', '1.00');
        $document = Document::factory()->create(['fund_id' => $fund->id, 'document_date' => '2026-01-02']);
        for ($i = 0; $i < 10; $i++) {
            $service->issue($document, $item->id, '0.001');
        }

        $total = '0.00';
        foreach ($receipt->receiptAllocations as $allocation) {
            $total = bcadd($total, (string) $allocation->amount, 2);
        }
        $this->assertSame('0.01', $total);
    }
}
