<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Fund;
use App\Models\Item;
use App\Models\PhysicalCount;
use App\Models\PhysicalCountItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\InventoryReportService;
use App\Services\Pdf\FormPdfService;
use App\Services\StockService;
use App\Support\Pdf\PdfNumberFormatter;
use App\Support\Pdf\PdfPagination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InventoryPdfTest extends TestCase
{
    use RefreshDatabase;

    private function supplyOfficer(): User
    {
        Role::findOrCreate('Supply Officer');
        $user = User::factory()->create();
        $user->assignRole('Supply Officer');

        return $user;
    }

    private function stockData(): array
    {
        $fund = Fund::factory()->create();
        $item = Item::factory()->create([
            'stock_number' => 'INV-PDF-1',
            'name' => 'Paper',
            'description' => 'A4 paper',
            'reorder_level' => '2.000',
        ]);
        $stock = app(StockService::class);
        $stock->receive(
            Document::factory()->create([
                'type' => 'IAR', 'fund_id' => $fund->id, 'document_date' => '2026-01-01',
            ]),
            $item->id,
            '5',
            '10',
        );
        $issueDocument = Document::factory()->create([
            'type' => 'RIS', 'fund_id' => $fund->id, 'document_date' => '2026-01-02',
        ]);
        $stock->issue($issueDocument, $item->id, '4');
        $issueDocument->update(['status' => 'posted', 'posted_at' => now()]);

        return [$fund, $item, $issueDocument];
    }

    private function capturePdfData(): void
    {
        $renderer = Mockery::mock(FormPdfService::class);
        $renderer->shouldReceive('download')->once()->andReturnUsing(function (...$arguments) {
            $this->capturedView = $arguments[0];
            $this->capturedData = $arguments[1];

            return response('%PDF-test', 200, ['Content-Type' => 'application/pdf']);
        });
        $this->app->instance(FormPdfService::class, $renderer);
    }

    private function pdfPageCount(string $pdf): int
    {
        preg_match_all('/\/Type\s*\/Page\b/', $pdf, $matches);

        return count($matches[0]);
    }

    public function test_report_pdfs_are_authorized_audited_and_leave_records_unchanged(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'Configured Entity']);
        $user = $this->supplyOfficer();
        $this->actingAs($user);
        [$fund, $item] = $this->stockData();
        $count = PhysicalCount::factory()->create([
            'count_date' => '2026-01-03',
            'document_id' => Document::factory()->create([
                'type' => 'RPCI', 'fund_id' => $fund->id, 'document_date' => '2026-01-03',
            ])->id,
        ]);
        $countLine = PhysicalCountItem::factory()->create([
            'physical_count_id' => $count->id,
            'item_id' => $item->id,
            'recorded_quantity' => '1.000',
            'counted_quantity' => '0.500',
            'remarks' => 'Short count',
        ]);
        $snapshots = [
            'fund' => DB::table('funds')->where('id', $fund->id)->value('updated_at'),
            'item' => DB::table('items')->where('id', $item->id)->value('updated_at'),
            'count' => DB::table('physical_counts')->where('id', $count->id)->value('updated_at'),
            'count_line' => DB::table('physical_count_items')->where('id', $countLine->id)->value('updated_at'),
            'count_document' => DB::table('documents')->where('id', $count->document_id)->value('updated_at'),
            'stock_movements' => DB::table('stock_movements')->where('fund_id', $fund->id)
                ->orderBy('id')->get()->map(fn ($movement): array => (array) $movement)->all(),
        ];
        $filters = ['fund_id' => $fund->id, 'item_id' => $item->id, 'from' => '2026-01-01', 'to' => '2026-01-03'];

        $stockResponse = $this->get(route('reports.stock-card.pdf', $filters));
        $stockResponse->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame(1, $this->pdfPageCount($stockResponse->getContent()));
        $ledgerResponse = $this->get(route('reports.supplies-ledger.pdf', $filters));
        $ledgerResponse->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame(1, $this->pdfPageCount($ledgerResponse->getContent()));
        $rsmiResponse = $this->get(route('reports.rsmi.pdf', [
            'fund_id' => $fund->id, 'from' => '2026-01-01', 'to' => '2026-01-03',
        ]));
        $rsmiResponse->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame(1, $this->pdfPageCount($rsmiResponse->getContent()));
        $rpciResponse = $this->get(route('physical-counts.pdf', $count));
        $rpciResponse->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame(1, $this->pdfPageCount($rpciResponse->getContent()));

        $stockAudit = Activity::where('subject_type', Item::class)->where('subject_id', $item->id)
            ->where('properties->form_code', 'Appendix 58')->firstOrFail();
        $ledgerAudit = Activity::where('subject_type', Item::class)->where('subject_id', $item->id)
            ->where('properties->form_code', 'Appendix 57')->firstOrFail();
        $rsmiAudit = Activity::where('subject_type', Fund::class)->where('subject_id', $fund->id)->latest('id')->firstOrFail();
        $rpciAudit = Activity::where('subject_type', Document::class)->where('subject_id', $count->document_id)->latest('id')->firstOrFail();

        foreach ([$stockAudit, $ledgerAudit, $rsmiAudit, $rpciAudit] as $audit) {
            $this->assertSame($user->id, $audit->causer_id);
            $this->assertSame('pdf', $audit->properties['format']);
        }
        $this->assertSame('Appendix 58', $stockAudit->properties['form_code']);
        $this->assertSame('Appendix 57', $ledgerAudit->properties['form_code']);
        $this->assertSame('Appendix 64', $rsmiAudit->properties['form_code']);
        $this->assertSame('Appendix 66', $rpciAudit->properties['form_code']);
        $this->assertSame($filters, $stockAudit->properties['filters']);
        $this->assertSame($filters, $ledgerAudit->properties['filters']);
        $this->assertSame(['fund_id' => $fund->id, 'from' => '2026-01-01', 'to' => '2026-01-03'], $rsmiAudit->properties['filters']);
        $this->assertSame(['physical_count_id' => $count->id], $rpciAudit->properties['filters']);
        $this->assertSame($snapshots['fund'], DB::table('funds')->where('id', $fund->id)->value('updated_at'));
        $this->assertSame($snapshots['item'], DB::table('items')->where('id', $item->id)->value('updated_at'));
        $this->assertSame($snapshots['count'], DB::table('physical_counts')->where('id', $count->id)->value('updated_at'));
        $this->assertSame($snapshots['count_line'], DB::table('physical_count_items')->where('id', $countLine->id)->value('updated_at'));
        $this->assertSame($snapshots['count_document'], DB::table('documents')->where('id', $count->document_id)->value('updated_at'));
        $this->assertSame(
            $snapshots['stock_movements'],
            DB::table('stock_movements')->where('fund_id', $fund->id)
                ->orderBy('id')->get()->map(fn ($movement): array => (array) $movement)->all(),
        );

        $unauthorized = User::factory()->create();
        $activityCount = Activity::count();
        $this->actingAs($unauthorized);
        $this->get(route('reports.stock-card.pdf', $filters))->assertForbidden();
        $this->get(route('reports.supplies-ledger.pdf', $filters))->assertForbidden();
        $this->get(route('reports.rsmi.pdf', ['fund_id' => $fund->id]))->assertForbidden();
        $this->get(route('physical-counts.pdf', $count))->assertForbidden();
        $this->assertSame($activityCount, Activity::count());
    }

    public function test_supplies_ledger_and_rsmi_render_totals_from_the_report_screens(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'Configured Entity']);
        $user = $this->supplyOfficer();
        $this->actingAs($user);
        [$fund, $item] = $this->stockData();
        $filters = ['fund_id' => $fund->id, 'item_id' => $item->id, 'from' => '2026-01-01', 'to' => '2026-01-02'];
        $screenLedger = app(InventoryReportService::class)->ledger(
            $fund->id, $item->id, $filters['from'], $filters['to'],
        );

        $this->capturePdfData();
        $this->get(route('reports.supplies-ledger.pdf', $filters))->assertOk();
        $this->assertSame('pdf.forms.supplies-ledger', $this->capturedView);
        $ledgerHtml = (new FormPdfService)->renderHtml($this->capturedView, $this->capturedData);
        $this->assertStringContainsString(PdfNumberFormatter::money($screenLedger['closing_value']), $ledgerHtml);
        $this->assertStringContainsString(PdfNumberFormatter::quantity($screenLedger['closing_quantity']), $ledgerHtml);

        $screenRows = app(InventoryReportService::class)->rsmi($fund->id, $filters['from'], $filters['to']);
        $screenTotal = $screenRows->reduce(
            fn (string $total, array $row): string => bcadd($total, $row['amount'], 2),
            '0.00',
        );
        $this->capturePdfData();
        $this->get(route('reports.rsmi.pdf', [
            'fund_id' => $fund->id, 'from' => $filters['from'], 'to' => $filters['to'],
        ]))->assertOk();
        $this->assertSame('pdf.forms.rsmi', $this->capturedView);
        $this->assertSame(PdfNumberFormatter::money($screenTotal), $this->capturedData['recapitulationTotal']);
        $rsmiHtml = (new FormPdfService)->renderHtml($this->capturedView, $this->capturedData);
        $this->assertStringContainsString(PdfNumberFormatter::money($screenTotal), $rsmiHtml);
        $this->assertStringContainsString('To be filled up by the Accounting Division/Unit', $rsmiHtml);
    }

    public function test_rsmi_continues_recap_rows_after_the_original_15_row_recap_area(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'Configured Entity']);
        $user = $this->supplyOfficer();
        $this->actingAs($user);
        $fund = Fund::factory()->create();
        $stock = app(StockService::class);
        for ($index = 1; $index <= 22; $index++) {
            $item = Item::factory()->create(['stock_number' => 'RSMI-'.$index]);
            $stock->receive(
                Document::factory()->create([
                    'type' => 'IAR', 'fund_id' => $fund->id, 'document_date' => '2026-01-01',
                ]),
                $item->id,
                '1',
                '1',
            );
            $issueDocument = Document::factory()->create([
                'type' => 'RIS', 'fund_id' => $fund->id, 'document_date' => '2026-01-02',
            ]);
            $stock->issue($issueDocument, $item->id, '1');
            $issueDocument->update(['status' => 'posted', 'posted_at' => now()]);
        }

        $response = $this->get(route('reports.rsmi.pdf', [
            'fund_id' => $fund->id, 'from' => '2026-01-01', 'to' => '2026-01-02',
        ]))->assertOk();

        $this->assertSame(2, $this->pdfPageCount($response->getContent()));
        $this->capturePdfData();
        $this->get(route('reports.rsmi.pdf', [
            'fund_id' => $fund->id, 'from' => '2026-01-01', 'to' => '2026-01-02',
        ]))->assertOk();
        $html = (new FormPdfService)->renderHtml($this->capturedView, $this->capturedData);
        $this->assertFalse($this->capturedData['pages'][0]['is_recap_page']);
        $this->assertTrue($this->capturedData['pages'][1]['is_recap_page']);
        $this->assertTrue($this->capturedData['pages'][1]['is_last']);
        $this->assertStringContainsString('Page 1 of 2', $html);
        $this->assertStringContainsString('Page 2 of 2', $html);
        $this->assertSame(1, substr_count($html, 'Posted by:'));
    }

    public function test_report_views_render_official_labels_and_rpci_variance(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'Configured Entity']);
        $user = $this->supplyOfficer();
        $this->actingAs($user);
        [$fund, $item] = $this->stockData();
        $count = PhysicalCount::factory()->create([
            'document_id' => Document::factory()->create([
                'type' => 'RPCI', 'fund_id' => $fund->id, 'document_date' => '2026-01-03',
                'fund_cluster' => 'FC-TEST',
            ])->id,
            'count_date' => '2026-01-03',
        ]);
        PhysicalCountItem::factory()->create([
            'physical_count_id' => $count->id,
            'item_id' => $item->id,
            'recorded_quantity' => '1.000',
            'counted_quantity' => '0.500',
            'remarks' => 'Short count',
        ]);
        $this->get(route('physical-counts.pdf', $count))->assertOk();
        $this->capturePdfData();
        $this->get(route('physical-counts.pdf', $count))->assertOk();
        $this->assertSame('pdf.forms.rpci', $this->capturedView);
        $html = (new FormPdfService)->renderHtml($this->capturedView, $this->capturedData);
        $this->assertStringContainsString('REPORT ON THE PHYSICAL COUNT OF INVENTORIES', $html);
        $this->assertStringContainsString('Type of Inventory Item', $html);
        $this->assertStringContainsString('FC-TEST', $html);
        $this->assertStringContainsString('-0.500', $html);
        $this->assertStringContainsString('Short count', $html);
        $this->assertStringContainsString('DRAFT - NOT POSTED', $html);

        $stockPage = PdfPagination::pages([[
            'date' => '2026-01-01', 'reference' => 'IAR-1', 'receipt_quantity' => '5.000',
            'issue_quantity' => '', 'office' => '', 'balance_quantity' => '5.000',
            'days_to_consume' => '',
        ]], 30);
        $stockHtml = (new FormPdfService)->renderHtml('pdf.forms.stock-card', [
            'entityName' => 'Configured Entity', 'fund' => $fund, 'item' => $item->load('unit'),
            'openingQuantity' => '0.000', 'closingQuantity' => '1.000',
            'reorderPoint' => '2.000', 'from' => '2026-01-01', 'to' => '2026-01-03', 'pages' => $stockPage,
        ]);
        $this->assertStringContainsString('STOCK CARD', $stockHtml);
        $this->assertStringContainsString('No. of Days to Consume', $stockHtml);
        $this->assertStringContainsString('INV-PDF-1', $stockHtml);

        $ledgerHtml = (new FormPdfService)->renderHtml('pdf.forms.supplies-ledger', [
            'entityName' => 'Configured Entity', 'fund' => $fund, 'item' => $item->load('unit'),
            'reorderPoint' => '2.000', 'openingQuantity' => '0.000', 'openingValue' => '0.00',
            'closingQuantity' => '1.000', 'closingValue' => '10.00',
            'from' => '2026-01-01', 'to' => '2026-01-03',
            'pages' => PdfPagination::pages([[
                'date' => '2026-01-01', 'reference' => 'IAR-1',
                'receipt_quantity' => '5.000', 'receipt_unit_cost' => '10.00', 'receipt_total_cost' => '50.00',
                'issue_quantity' => '', 'issue_unit_cost' => '', 'issue_total_cost' => '',
                'balance_quantity' => '5.000', 'balance_unit_cost' => '', 'balance_total_cost' => '50.00',
            ]], 30),
        ]);
        $this->assertStringContainsString('SUPPLIES LEDGER CARD', $ledgerHtml);
        $this->assertStringContainsString('Unit Cost', $ledgerHtml);
        $this->assertStringContainsString('Item Code', $ledgerHtml);
    }

    public function test_rpc_i_pdf_paginates_and_places_certification_on_last_page(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'Configured Entity']);
        $user = $this->supplyOfficer();
        $this->actingAs($user);
        $fund = Fund::factory()->create();
        $count = PhysicalCount::factory()->create([
            'document_id' => Document::factory()->create(['type' => 'RPCI', 'fund_id' => $fund->id])->id,
        ]);
        for ($index = 1; $index <= 23; $index++) {
            PhysicalCountItem::factory()->create([
                'physical_count_id' => $count->id,
                'item_id' => Item::factory()->create(['stock_number' => 'RPC-'.$index])->id,
            ]);
        }
        $pdfResponse = $this->get(route('physical-counts.pdf', $count))->assertOk();
        $this->assertSame(2, $this->pdfPageCount($pdfResponse->getContent()));
        $this->capturePdfData();
        $this->get(route('physical-counts.pdf', $count))->assertOk();
        $html = (new FormPdfService)->renderHtml($this->capturedView, $this->capturedData);

        $this->assertCount(2, $this->capturedData['pages']);
        $this->assertStringContainsString('Page 1 of 2', $html);
        $this->assertStringContainsString('Page 2 of 2', $html);
        $this->assertSame(1, substr_count($html, 'Certified Correct by:'));
    }
}
