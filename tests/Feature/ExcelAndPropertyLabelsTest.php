<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Document;
use App\Models\Fund;
use App\Models\Item;
use App\Models\Office;
use App\Models\PhysicalCount;
use App\Models\PropertyAssignment;
use App\Models\PropertyRecord;
use App\Models\Setting;
use App\Models\User;
use App\Services\Excel\ExcelReportService;
use App\Services\Pdf\FormPdfService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExcelAndPropertyLabelsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'Supply Officer'): User
    {
        Role::findOrCreate($role);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_excel_export_has_metadata_typed_values_and_formula_injection_protection(): void
    {
        $actor = $this->user();
        Setting::updateOrCreate(['key' => 'entity_name'], ['value' => '=Injected Entity']);
        $subject = new Item;
        $response = app(ExcelReportService::class)->download(
            'Example Report', ['Item', 'Quantity'], [['+SUM(A1:A2)', '12.500']], ['B' => '0.000'],
            'example.xlsx', 'TEST', $subject, $actor, ['office_id' => 7], 'FC-1', '2026-01',
        );

        $spreadsheet = IOFactory::load($response->getFile()->getPathname());
        $sheet = $spreadsheet->getActiveSheet();
        $this->assertSame('Example Report', $sheet->getCell('A1')->getValue());
        $this->assertSame("Entity Name: '=Injected Entity", $sheet->getCell('A2')->getValue());
        $this->assertSame('FC-1', str_replace('Fund Cluster: ', '', $sheet->getCell('A3')->getValue()));
        $this->assertSame('Item', $sheet->getCell('A7')->getValue());
        $this->assertSame("'+SUM(A1:A2)", $sheet->getCell('A8')->getValue());
        $this->assertSame('n', $sheet->getCell('B8')->getDataType());
        $this->assertEquals(12.5, $sheet->getCell('B8')->getValue());
        $this->assertSame(1, Activity::where('description', 'Generated Excel report')->count());
    }

    public function test_excel_report_routes_use_filters_and_write_audit_rows_without_changing_stock(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $fund = Fund::factory()->create();
        $item = Item::factory()->create(['stock_number' => 'XLS-1']);
        app(StockService::class)->receive(
            \App\Models\Document::factory()->create(['type' => 'IAR', 'fund_id' => $fund->id, 'document_date' => '2026-01-02']),
            $item->id, '3', '10',
        );
        $before = \App\Models\StockMovement::count();
        $filters = ['fund_id' => $fund->id, 'item_id' => $item->id, 'from' => '2026-01-01', 'to' => '2026-01-31'];
        $this->get(route('reports.stock-card.excel', $filters))->assertOk();
        $this->get(route('reports.supplies-ledger.excel', $filters))->assertOk();
        $this->get(route('reports.rsmi.excel', ['fund_id' => $fund->id, 'from' => $filters['from'], 'to' => $filters['to']]))->assertOk();

        $rpci = PhysicalCount::factory()->create(['document_id' => Document::factory()->create(['type' => 'RPCI', 'fund_id' => $fund->id])->id]);
        $rpcsp = PhysicalCount::factory()->create(['document_id' => Document::factory()->create(['type' => 'RPCSP', 'fund_id' => $fund->id])->id]);
        $rpcppe = PhysicalCount::factory()->create(['document_id' => Document::factory()->create(['type' => 'RPCPPE', 'fund_id' => $fund->id])->id]);
        $ppe = PropertyRecord::factory()->create(['classification' => 'ppe', 'fund_id' => $fund->id]);
        $this->get(route('physical-counts.excel', $rpci))->assertOk();
        $this->get(route('semi-expendable.registry.excel'))->assertOk();
        $this->get(route('semi-expendable.counts.excel', $rpcsp))->assertOk();
        $this->get(route('ppe.counts.excel', $rpcppe))->assertOk();
        $this->get(route('ppe.ledger.excel', $ppe))->assertOk();
        $this->get(route('ppe.depreciation.schedule.excel', ['period' => '2026-01']))->assertOk();

        $this->assertSame(9, Activity::where('description', 'Generated Excel report')->count());
        $this->assertSame($before, \App\Models\StockMovement::count());
        $this->assertSame('XLS-1', Item::findOrFail($item->id)->stock_number);
        $exportLog = Activity::where('description', 'Generated Excel report')->firstOrFail();
        $this->assertSame('xlsx', $exportLog->properties['format']);
        $this->assertSame((string) $fund->id, (string) $exportLog->properties['filters']['fund_id']);
    }

    public function test_property_label_pdf_contains_protected_qr_targets_uses_configured_size_and_audits(): void
    {
        Setting::updateOrCreate(['key' => 'property_label_size'], ['value' => '70x35']);
        $user = $this->user();
        $fund = Fund::factory()->create();
        $office = Office::factory()->create();
        $record = PropertyRecord::factory()->create(['classification' => 'ppe', 'fund_id' => $fund->id]);
        PropertyAssignment::factory()->create(['property_record_id' => $record->id, 'office_id' => $office->id]);
        $this->actingAs($user)->get(route('property-labels.pdf', ['record_id' => $record->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $activity = Activity::where('description', 'Generated PDF form')->firstOrFail();
        $this->assertSame('Property QR Labels', $activity->properties['form_code']);
        $this->assertSame('70x35', $activity->properties['filters']['label_size']);
        $this->assertSame([$record->id], $activity->properties['filters']['property_record_ids']);
        $this->get(route('ppe.show', $record))->assertOk();
    }

    public function test_qr_label_data_encodes_record_url_and_label_dimensions(): void
    {
        Setting::updateOrCreate(['key' => 'property_label_size'], ['value' => '70x35']);
        $user = $this->user();
        $record = PropertyRecord::factory()->create(['classification' => 'ppe']);
        $captured = null;
        $renderer = Mockery::mock(FormPdfService::class);
        $renderer->shouldReceive('download')->once()->andReturnUsing(function (...$arguments) use (&$captured) {
            $captured = $arguments[1];

            return response('%PDF-test', 200, ['Content-Type' => 'application/pdf']);
        });
        $this->app->instance(FormPdfService::class, $renderer);

        $this->actingAs($user)->get(route('property-labels.pdf', ['record_id' => $record->id]))->assertOk();
        $label = $captured['pages'][0][0];
        $this->assertSame(70, $captured['labelWidth']);
        $this->assertSame(35, $captured['labelHeight']);
        $this->assertSame(route('ppe.show', $record, true), $label['qr_target']);
        $this->assertStringContainsString('<svg', $label['qr_svg']);
    }

    public function test_requesting_officer_can_only_print_own_office_label_batch(): void
    {
        $requester = $this->user('Requesting Officer');
        $ownOffice = Office::factory()->create();
        Employee::factory()->create(['user_id' => $requester->id, 'office_id' => $ownOffice->id]);
        $own = PropertyRecord::factory()->create(['classification' => 'ppe']);
        PropertyAssignment::factory()->create(['property_record_id' => $own->id, 'office_id' => $ownOffice->id]);
        $otherOffice = Office::factory()->create();
        $other = PropertyRecord::factory()->create(['classification' => 'ppe']);
        PropertyAssignment::factory()->create(['property_record_id' => $other->id, 'office_id' => $otherOffice->id]);

        $this->actingAs($requester)->get(route('property-labels.pdf', ['classification' => 'ppe', 'office_id' => $otherOffice->id]))->assertForbidden();
        $this->get(route('property-labels.pdf', ['classification' => 'ppe']))->assertOk();

        $otherCount = PhysicalCount::factory()->create(['document_id' => Document::factory()->create([
            'type' => 'RPCSP', 'office_id' => $otherOffice->id,
        ])->id]);
        $ownCount = PhysicalCount::factory()->create(['document_id' => Document::factory()->create([
            'type' => 'RPCSP', 'office_id' => $ownOffice->id,
        ])->id]);
        $this->get(route('semi-expendable.counts.excel', $otherCount))->assertForbidden();
        $this->get(route('semi-expendable.counts.excel', $ownCount))->assertOk();
    }
}
