<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Iar;
use App\Models\IarItem;
use App\Models\Item;
use App\Models\Office;
use App\Models\Ris;
use App\Models\RisItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\Pdf\FormPdfService;
use App\Support\Pdf\PdfPagination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupplyPdfTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        Role::findOrCreate($role);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function assertPdfAudit(Document $document, User $user, string $formCode): void
    {
        $activity = Activity::query()
            ->where('subject_type', Document::class)
            ->where('subject_id', $document->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($user->id, $activity->causer_id);
        $this->assertSame($formCode, $activity->properties['form_code']);
        $this->assertSame('pdf', $activity->properties['format']);
        $this->assertSame([], $activity->properties['filters']);
    }

    public function test_iar_pdf_is_authorized_audited_and_read_only(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'Configured Entity']);
        $user = $this->userWithRole('Supply Officer');
        $iar = Iar::factory()->create();
        IarItem::factory()->create([
            'iar_id' => $iar->id,
            'item_id' => Item::factory()->create(['stock_number' => 'IAR-STOCK-1'])->id,
            'quantity' => '1.250',
        ]);
        $documentId = $iar->document_id;
        $iarUpdatedAt = DB::table('iars')->where('id', $iar->id)->value('updated_at');
        $documentUpdatedAt = DB::table('documents')->where('id', $documentId)->value('updated_at');
        $lineUpdatedAt = DB::table('iar_items')->where('iar_id', $iar->id)->value('updated_at');

        $this->actingAs($user)->get(route('iars.pdf', $iar))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertPdfAudit($iar->document, $user, 'Appendix 62');
        $this->assertSame($iarUpdatedAt, DB::table('iars')->where('id', $iar->id)->value('updated_at'));
        $this->assertSame($documentUpdatedAt, DB::table('documents')->where('id', $documentId)->value('updated_at'));
        $this->assertSame($lineUpdatedAt, DB::table('iar_items')->where('iar_id', $iar->id)->value('updated_at'));

        $unauthorized = User::factory()->create();
        $activityCount = Activity::count();
        $this->actingAs($unauthorized)
            ->get(route('iars.pdf', $iar))
            ->assertForbidden();
        $this->assertSame($activityCount, Activity::count());
    }

    public function test_ris_pdf_enforces_requester_office_scope_and_is_read_only(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'Configured Entity']);
        $office = Office::factory()->create();
        $requester = $this->userWithRole('Requesting Officer');
        Employee::factory()->create(['user_id' => $requester->id, 'office_id' => $office->id]);
        $ris = Ris::factory()->create();
        $ris->document->update(['office_id' => $office->id]);
        $line = RisItem::factory()->create([
            'ris_id' => $ris->id,
            'item_id' => Item::factory()->create(['stock_number' => 'RIS-STOCK-1'])->id,
            'quantity_requested' => '5',
            'quantity_issued' => '3',
        ]);
        $documentId = $ris->document_id;
        $documentUpdatedAt = DB::table('documents')->where('id', $documentId)->value('updated_at');
        $lineUpdatedAt = DB::table('ris_items')->where('id', $line->id)->value('updated_at');

        $this->actingAs($requester)->get(route('ris.pdf', $ris))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertPdfAudit($ris->document, $requester, 'Appendix 63');
        $this->assertSame($documentUpdatedAt, DB::table('documents')->where('id', $documentId)->value('updated_at'));
        $this->assertSame($lineUpdatedAt, DB::table('ris_items')->where('id', $line->id)->value('updated_at'));

        $otherOfficeRis = Ris::factory()->create();
        $activityCount = Activity::count();
        $this->get(route('ris.pdf', $otherOfficeRis))->assertForbidden();
        $this->assertSame($activityCount, Activity::count());
    }

    public function test_iar_and_ris_blade_views_render_form_labels_and_values(): void
    {
        $iar = Iar::factory()->create();
        $iarLine = IarItem::factory()->create([
            'iar_id' => $iar->id,
            'item_id' => Item::factory()->create([
                'stock_number' => 'ST-HTML-IAR',
                'name' => 'Bond paper',
                'description' => 'A4 bond paper',
            ])->id,
            'quantity' => '2.500',
        ]);
        $iarHtml = app(FormPdfService::class)->renderHtml('pdf.forms.iar', [
            'document' => $iar->document->load('office'),
            'entityName' => 'Test Entity',
            'supplier' => 'Test Supplier',
            'purchaseOrderNumber' => 'PO-HTML-1',
            'purchaseOrderDate' => '2026-01-02',
            'invoiceNumber' => 'INV-HTML-1',
            'invoiceDate' => '2026-01-03',
            'complete' => false,
            'partialQuantities' => 'ST-HTML-IAR 2.500 piece',
            'inspector' => null,
            'receiver' => null,
            'watermark' => 'DRAFT - NOT POSTED',
            'pages' => PdfPagination::pages([[
                'stock_number' => $iarLine->item->stock_number,
                'description' => $iarLine->item->description,
                'unit' => 'piece',
                'quantity' => '2.500',
            ]], 13),
        ]);

        $this->assertStringContainsString('INSPECTION AND ACCEPTANCE REPORT', $iarHtml);
        $this->assertStringContainsString('Fund Cluster', $iarHtml);
        $this->assertStringContainsString('PO-HTML-1', $iarHtml);
        $this->assertStringContainsString('ST-HTML-IAR', $iarHtml);
        $this->assertStringContainsString('DRAFT - NOT POSTED', $iarHtml);

        $ris = Ris::factory()->create();
        $risHtml = app(FormPdfService::class)->renderHtml('pdf.forms.ris', [
            'document' => $ris->document->load('office'),
            'entityName' => 'Test Entity',
            'purpose' => 'Office supplies',
            'watermark' => 'DRAFT - NOT POSTED',
            'signatories' => [
                'requested_by' => null, 'approved_by' => null, 'issued_by' => null, 'received_by' => null,
            ],
            'pages' => PdfPagination::pages([[
                'stock_number' => 'ST-HTML-RIS',
                'unit' => 'box',
                'description' => 'Pens',
                'requested' => '5.000',
                'issued' => '3.000',
                'remarks' => 'Shortfall: 2.000',
            ]], 20),
        ]);

        $this->assertStringContainsString('REQUISITION AND ISSUE SLIP', $risHtml);
        $this->assertStringContainsString('Stock Available?', $risHtml);
        $this->assertStringContainsString('Purpose:', $risHtml);
        $this->assertStringContainsString('Shortfall: 2.000', $risHtml);
        $this->assertStringContainsString('AO 6/15/02', $risHtml);
        $this->assertStringContainsString('DRAFT - NOT POSTED', $risHtml);
    }

    public function test_iar_pagination_repeats_blank_rows_but_places_signatures_once(): void
    {
        $iar = Iar::factory()->create();
        $lines = [];
        for ($index = 1; $index <= 14; $index++) {
            $lines[] = ['stock_number' => 'S-'.$index, 'description' => 'Item '.$index, 'unit' => 'piece', 'quantity' => '1.000'];
        }
        $pages = PdfPagination::pages($lines, 13);
        $html = app(FormPdfService::class)->renderHtml('pdf.forms.iar', [
            'document' => $iar->document->load('office'),
            'entityName' => 'Test Entity',
            'supplier' => '',
            'purchaseOrderNumber' => '',
            'purchaseOrderDate' => '',
            'invoiceNumber' => '',
            'invoiceDate' => '',
            'complete' => true,
            'partialQuantities' => '',
            'inspector' => null,
            'receiver' => null,
            'watermark' => 'DRAFT - NOT POSTED',
            'pages' => $pages,
        ]);

        $this->assertCount(2, $pages);
        $this->assertSame(13, count($pages[0]['rows']));
        $this->assertSame(13, count($pages[1]['rows']));
        $this->assertSame(1, substr_count($html, 'Inspection Officer/Inspection Committee'));
        $this->assertStringContainsString('Page 1 of 2', $html);
        $this->assertStringContainsString('Page 2 of 2', $html);
    }

    public function test_ris_pagination_repeats_column_headings_and_keeps_signatures_on_last_page(): void
    {
        $ris = Ris::factory()->create();
        $lines = [];
        for ($index = 1; $index <= 21; $index++) {
            $lines[] = [
                'stock_number' => 'RIS-'.$index,
                'unit' => 'box',
                'description' => 'Pens',
                'requested' => '1.000',
                'issued' => '1.000',
                'remarks' => '',
            ];
        }
        $html = app(FormPdfService::class)->renderHtml('pdf.forms.ris', [
            'document' => $ris->document->load('office'),
            'entityName' => 'Test Entity',
            'purpose' => 'One purpose only',
            'watermark' => 'DRAFT - NOT POSTED',
            'signatories' => [
                'requested_by' => null, 'approved_by' => null, 'issued_by' => null, 'received_by' => null,
            ],
            'pages' => PdfPagination::pages($lines, 20),
        ]);

        $this->assertSame(1, substr_count($html, 'One purpose only'));
        $this->assertSame(1, substr_count($html, 'AO 6/15/02'));
        $this->assertStringContainsString('Page 1 of 2', $html);
        $this->assertStringContainsString('Page 2 of 2', $html);
        $this->assertSame(2, substr_count($html, 'Stock Available?'));
    }
}
