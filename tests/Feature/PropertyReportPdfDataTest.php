<?php

namespace Tests\Feature;

use App\Models\DepreciationEntry;
use App\Models\DepreciationReversal;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Office;
use App\Models\PropertyAssignment;
use App\Models\PropertyDocumentItem;
use App\Models\PropertyRecord;
use App\Models\User;
use App\Services\Pdf\FormPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PropertyReportPdfDataTest extends TestCase
{
    use RefreshDatabase;

    private function supplyOfficer(): User
    {
        Role::findOrCreate('Supply Officer');
        $user = User::factory()->create();
        $user->assignRole('Supply Officer');

        return $user;
    }

    private function capturePdf(): void
    {
        $renderer = Mockery::mock(FormPdfService::class);
        $renderer->shouldReceive('download')->once()->andReturnUsing(function (...$arguments) {
            $this->capturedView = $arguments[0];
            $this->capturedData = $arguments[1];

            return response('%PDF-test', 200, ['Content-Type' => 'application/pdf']);
        });
        $this->app->instance(FormPdfService::class, $renderer);
    }

    public function test_regspi_distinguishes_issued_ics_from_returned_rrsp(): void
    {
        $user = $this->supplyOfficer();
        $fund = \App\Models\Fund::factory()->create();
        $office = Office::factory()->create();
        $employee = Employee::factory()->create(['office_id' => $office->id]);
        $record = PropertyRecord::factory()->create(['classification' => 'semi_expendable_low', 'fund_id' => $fund->id, 'acquisition_cost' => '1250.00']);
        $ics = Document::factory()->create(['type' => 'ICS', 'fund_id' => $fund->id, 'office_id' => $office->id]);
        $rrsp = Document::factory()->create(['type' => 'RRSP', 'fund_id' => $fund->id, 'office_id' => $office->id]);
        foreach ([$ics, $rrsp] as $document) {
            PropertyDocumentItem::create(['document_id' => $document->id, 'property_record_id' => $record->id]);
            PropertyAssignment::create(['property_record_id' => $record->id, 'employee_id' => $employee->id, 'office_id' => $office->id, 'document_id' => $document->id, 'assigned_at' => $document->document_date]);
        }
        foreach ([$ics, $rrsp] as $document) $document->update(['status' => 'posted', 'posted_at' => now()]);

        $this->capturePdf();
        $this->actingAs($user)->get(route('semi-expendable.registry.pdf'))->assertOk();
        $rows = collect($this->capturedData['rows'])->keyBy('reference');
        $this->assertSame('1.000', $rows[$ics->document_number]['issued']);
        $this->assertSame('', $rows[$ics->document_number]['returned']);
        $this->assertSame('1.000', $rows[$rrsp->document_number]['returned']);
        $this->assertSame('Returned', $rows[$rrsp->document_number]['status']);
    }

    public function test_ppelc_calculates_accumulated_depreciation_and_carrying_value_net_of_reversed_period(): void
    {
        $user = $this->supplyOfficer();
        $record = PropertyRecord::factory()->create([
            'classification' => 'ppe', 'acquisition_cost' => '1000.00', 'residual_value' => '100.00',
        ]);
        $firstDocument = Document::factory()->create(['type' => 'DEP']);
        $secondDocument = Document::factory()->create(['type' => 'DEP']);
        $first = DepreciationEntry::create(['property_record_id' => $record->id, 'document_id' => $firstDocument->id, 'period' => '2026-01-01', 'amount' => '100.00', 'revision' => 1]);
        $second = DepreciationEntry::create(['property_record_id' => $record->id, 'document_id' => $secondDocument->id, 'period' => '2026-02-01', 'amount' => '100.00', 'revision' => 1]);
        $reversalDocument = Document::factory()->create([
            'type' => 'REV', 'reverses_document_id' => $secondDocument->id,
        ]);
        DepreciationReversal::create(['depreciation_entry_id' => $second->id, 'document_id' => $reversalDocument->id, 'amount' => '-100.00']);
        $firstDocument->update(['status' => 'posted', 'posted_at' => now()]);
        $secondDocument->update(['status' => 'posted', 'posted_at' => now()]);
        $reversalDocument->update(['status' => 'posted', 'posted_at' => now()]);

        $this->capturePdf();
        $this->actingAs($user)->get(route('ppe.ledger.pdf', $record))->assertOk();
        $rows = collect($this->capturedData['pages'])->flatMap(fn ($page) => $page['rows'])->filter()->values();
        $this->assertSame('100.00', $rows[0]['period_depreciation']);
        $this->assertSame('100.00', $rows[0]['accumulated_depreciation']);
        $this->assertSame('100.00', $rows[0]['residual_value']);
        $this->assertSame('900.00', $rows[0]['carrying_amount']);
        $this->assertSame('0.00', $rows[1]['period_depreciation']);
        $this->assertSame('100.00', $rows[1]['accumulated_depreciation']);
        $this->assertSame('900.00', $rows[1]['carrying_amount']);
        $this->assertStringContainsString($reversalDocument->document_number, $rows[1]['reference']);
    }

    public function test_property_card_calculates_custody_receipt_issue_balance_and_shows_cost_once(): void
    {
        $user = $this->supplyOfficer();
        $office = Office::factory()->create();
        $employee = Employee::factory()->create(['office_id' => $office->id]);
        $record = PropertyRecord::factory()->create(['acquisition_cost' => '7250.00']);
        $documents = [
            Document::factory()->create(['type' => 'IAR']),
            Document::factory()->create(['type' => 'ICS']),
            Document::factory()->create(['type' => 'RRSP']),
        ];
        foreach ($documents as $document) {
            PropertyAssignment::create(['property_record_id' => $record->id, 'employee_id' => $employee->id, 'office_id' => $office->id, 'document_id' => $document->id, 'assigned_at' => $document->document_date]);
        }
        foreach ($documents as $document) $document->update(['status' => 'posted', 'posted_at' => now()]);

        $this->capturePdf();
        $this->actingAs($user)->get(route('ppe.card.pdf', $record))->assertOk();
        $rows = collect($this->capturedData['pages'])->flatMap(fn ($page) => $page['rows'])->filter()->values();
        $this->assertSame('1.000', $rows[0]['receipt']);
        $this->assertSame('1.000', $rows[0]['balance']);
        $this->assertSame('1.000', $rows[1]['issue']);
        $this->assertSame('0.000', $rows[1]['balance']);
        $this->assertSame('1.000', $rows[2]['receipt']);
        $this->assertSame('1.000', $rows[2]['balance']);
        $this->assertSame('7,250.00', $rows[0]['amount']);
        $this->assertSame('', $rows[1]['amount']);
        $this->assertSame('', $rows[2]['amount']);
    }
}
