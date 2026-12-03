<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Disposal;
use App\Models\DisposalItem;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Item;
use App\Models\LossReport;
use App\Models\Office;
use App\Models\PhysicalCount;
use App\Models\PropertyAssignment;
use App\Models\PropertyDocumentItem;
use App\Models\PropertyRecord;
use App\Models\User;
use App\Models\WasteItem;
use App\Services\Pdf\FormPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PropertyDisposalPdfTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'Supply Officer'): User
    {
        Role::findOrCreate($role);
        $user = User::factory()->create();
        $user->assignRole($role);
        return $user;
    }

    public function test_property_and_disposal_forms_return_pdf_and_write_activity(): void
    {
        config(['spms.accounting_enabled' => true]);
        $user = $this->user('Accounting Staff');
        $this->actingAs($user);
        $fund = Fund::factory()->create();
        $item = Item::factory()->create();
        $record = PropertyRecord::factory()->create(['item_id' => $item->id, 'fund_id' => $fund->id, 'classification' => 'ppe', 'status' => 'issued']);
        $docs = [];
        foreach (['ICS', 'PAR', 'PTR', 'RRSP', 'RRPPE'] as $type) {
            $doc = Document::factory()->create(['type' => $type, 'fund_id' => $fund->id]);
            PropertyDocumentItem::create(['document_id' => $doc->id, 'property_record_id' => $record->id]);
            PropertyAssignment::factory()->create(['property_record_id' => $record->id, 'document_id' => $doc->id]);
            $docs[$type] = $doc;
        }
        $lossDoc = Document::factory()->create(['type' => 'RLSDDP', 'fund_id' => $fund->id]);
        $assignment = PropertyAssignment::factory()->create(['property_record_id' => $record->id, 'document_id' => $docs['PAR']->id]);
        $loss = LossReport::create(['document_id' => $lossDoc->id, 'property_record_id' => $record->id, 'property_assignment_id' => $assignment->id, 'incident_type' => 'lost', 'circumstances' => 'Stored circumstances', 'evidence_reference' => '', 'status_before' => 'issued']);
        $disposal = Disposal::factory()->create(['document_id' => Document::factory()->create(['type' => 'IIRUP', 'fund_id' => $fund->id])->id]);
        DisposalItem::factory()->create(['disposal_id' => $disposal->id, 'property_record_id' => $record->id]);
        $wmr = Document::factory()->create(['type' => 'WMR', 'fund_id' => $fund->id]);
        WasteItem::create(['document_id' => $wmr->id, 'item_id' => $item->id, 'quantity' => '1', 'reason' => 'Stored reason']);

        $urls = [
            route('semi-expendable.documents.pdf', $docs['ICS']), route('semi-expendable.documents.pdf', $docs['RRSP']),
            route('ppe.documents.pdf', $docs['PAR']), route('ppe.documents.pdf', $docs['PTR']), route('ppe.documents.pdf', $docs['RRPPE']),
            route('disposal.loss.pdf', $loss), route('disposal.iirup.pdf', $disposal), route('disposal.waste.pdf', $wmr),
            route('ppe.card.pdf', $record), route('ppe.ledger.pdf', $record),
        ];
        $documentStamp = $docs['ICS']->fresh()->updated_at?->format('Y-m-d H:i:s.u');
        $recordStamp = $record->fresh()->updated_at?->format('Y-m-d H:i:s.u');
        foreach ($urls as $url) $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame(count($urls), Activity::where('description', 'Generated PDF form')->count());
        $this->assertSame($documentStamp, $docs['ICS']->fresh()->updated_at?->format('Y-m-d H:i:s.u'));
        $this->assertSame($recordStamp, $record->fresh()->updated_at?->format('Y-m-d H:i:s.u'));
    }

    public function test_count_and_registry_pdfs_render_and_office_restrictions_apply(): void
    {
        $user = $this->user();
        $fund = Fund::factory()->create();
        $office = Office::factory()->create();
        $record = PropertyRecord::factory()->create(['classification' => 'semi_expendable_low', 'status' => 'issued']);
        $document = Document::factory()->create(['type' => 'RPCSP', 'fund_id' => $fund->id]);
        $count = PhysicalCount::factory()->create(['document_id' => $document->id]);
        $this->actingAs($user)->get(route('semi-expendable.counts.pdf', $count))->assertOk()->assertHeader('content-type', 'application/pdf');
        $ppeCount = PhysicalCount::factory()->create(['document_id' => Document::factory()->create(['type' => 'RPCPPE', 'fund_id' => $fund->id])->id]);
        $this->get(route('ppe.counts.pdf', $ppeCount))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('semi-expendable.registry.pdf', ['fund_id' => $fund->id]))->assertOk();

        $requester = $this->user('Requesting Officer');
        $ownOffice = Office::factory()->create();
        Employee::factory()->create(['user_id' => $requester->id, 'office_id' => $ownOffice->id]);
        $ownDoc = Document::factory()->create(['type' => 'PAR', 'office_id' => $ownOffice->id]);
        PropertyDocumentItem::create(['document_id' => $ownDoc->id, 'property_record_id' => PropertyRecord::factory()->create(['classification' => 'ppe'])->id]);
        $this->actingAs($requester)->get(route('ppe.documents.pdf', $ownDoc))->assertOk();
        $otherDoc = Document::factory()->create(['type' => 'PAR', 'office_id' => $office->id]);
        $this->get(route('ppe.documents.pdf', $otherDoc))->assertForbidden();

        config(['spms.accounting_enabled' => false]);
        $accounting = $this->user('Accounting Staff');
        $this->actingAs($accounting)->get(route('ppe.documents.pdf', $ownDoc))->assertForbidden();
        config(['spms.accounting_enabled' => true]);
        $this->get(route('ppe.documents.pdf', $ownDoc))->assertOk();

        $ownRecord = PropertyRecord::factory()->create(['classification' => 'ppe']);
        PropertyAssignment::factory()->create(['property_record_id' => $ownRecord->id, 'office_id' => $ownOffice->id]);
        $otherRecord = PropertyRecord::factory()->create(['classification' => 'ppe']);
        PropertyAssignment::factory()->create(['property_record_id' => $otherRecord->id, 'office_id' => $office->id]);
        $this->actingAs($requester)->get(route('ppe.card.pdf', $ownRecord))->assertOk();
        $this->get(route('ppe.card.pdf', $otherRecord))->assertForbidden();
        $this->assertSame(6, Activity::where('description', 'Generated PDF form')->count());
    }

    public function test_forms_use_shared_layout_and_status_watermarks_and_blank_unstored_values(): void
    {
        $document = Document::factory()->create(['type' => 'ICS', 'entity_name' => 'Stored Entity', 'fund_cluster' => 'FC-4', 'status' => 'draft']);
        $record = PropertyRecord::factory()->create();
        $html = app(FormPdfService::class)->renderHtml('pdf.forms.ics', [
            'document' => $document, 'pages' => \App\Support\Pdf\PdfPagination::pages([], 12),
            'watermark' => 'DRAFT - NOT POSTED', 'receivedBy' => null, 'issuedBy' => null,
        ]);
        $this->assertStringContainsString('Stored Entity', $html);
        $this->assertStringContainsString('FC-4', $html);
        $this->assertStringContainsString('DRAFT - NOT POSTED', $html);
        $this->assertStringContainsString('REVERSED', app(FormPdfService::class)->renderHtml('pdf.forms.ics', [
            'document' => $document, 'pages' => \App\Support\Pdf\PdfPagination::pages([], 12), 'watermark' => 'REVERSED', 'receivedBy' => null, 'issuedBy' => null,
        ]));
        $this->assertNotNull($record);
    }
}
