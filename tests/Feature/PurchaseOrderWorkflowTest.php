<?php

namespace Tests\Feature;

use App\Enums\ItemClassification;
use App\Enums\ItemKind;
use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\ClassificationMapping;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Office;
use App\Models\PoImport;
use App\Models\PurchaseOrder;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PurchaseOrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Supply Officer');
        $this->actingAs($user);
    }

    private function validData(): array
    {
        $category = Category::factory()->create();
        $account = ChartOfAccount::factory()->create();
        ClassificationMapping::create(['category_id' => $category->id, 'chart_of_account_id' => $account->id, 'classification' => ItemKind::Property]);

        return [
            'token' => session('po_preview.token'), 'po_number' => 'PO-2026-001', 'po_date' => '2026-12-01',
            'mode_of_procurement' => 'Public Bidding', 'fund_id' => Fund::factory()->create()->id,
            'office_id' => Office::factory()->create()->id, 'signatory_id' => Employee::factory()->create()->id,
            'responsibility_center_code' => 'RC-01', 'new_supplier' => 'Example supplier',
            'items' => [[
                'description' => 'Example equipment', 'new_unit_name' => 'Piece', 'new_unit_abbreviation' => 'pc',
                'category_id' => $category->id, 'chart_of_account_id' => $account->id,
                'quantity' => '2', 'unit_cost' => '5000.00', 'total' => '10000.00', 'classification' => 'auto',
            ]],
        ];
    }

    public function test_manual_preview_does_not_save_and_confirmation_creates_audited_po(): void
    {
        $this->post(route('purchase-orders.start'), ['source' => 'manual'])->assertRedirect(route('purchase-orders.preview'));
        $this->get(route('purchase-orders.preview'))->assertOk();
        $this->assertDatabaseCount('purchase_orders', 0);
        $data = $this->validData();
        $this->post(route('purchase-orders.confirm'), $data)->assertRedirect(route('purchase-orders.index'))->assertSessionHasNoErrors();
        $po = PurchaseOrder::firstOrFail();
        $this->assertSame(ItemClassification::SemiExpendableLow, $po->items->first()->classification);
        $this->assertSame('Example supplier', $po->supplier->name);
        $this->assertSame('Piece', $po->items->first()->unit->name);
        $this->assertDatabaseHas('activity_log', ['subject_type' => PurchaseOrder::class, 'subject_id' => $po->id, 'event' => 'created']);
        $this->assertDatabaseCount('po_imports', 0);
        $this->get(route('purchase-orders.show', $po))->assertOk()->assertSee('Example equipment');
        $this->from(route('purchase-orders.preview'))->post(route('purchase-orders.confirm'), $data)->assertSessionHasErrors('token');
    }

    public function test_invalid_rows_do_not_create_business_records(): void
    {
        $this->post(route('purchase-orders.start'), ['source' => 'manual']);
        $data = $this->validData();
        $data['items'][0]['quantity'] = '1.5';
        $data['items'][0]['total'] = '1';
        $this->from(route('purchase-orders.preview'))->post(route('purchase-orders.confirm'), $data)
            ->assertSessionHasErrors(['items.0.quantity', 'items.0.total']);
        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseMissing('suppliers', ['name' => 'Example supplier']);
        $this->assertDatabaseMissing('units', ['name' => 'Piece']);
    }

    public function test_upload_stores_original_only_after_confirmation_and_rejects_duplicate(): void
    {
        $content = $this->get(route('purchase-orders.template'))->streamedContent();
        $file = UploadedFile::fake()->createWithContent('po.csv', $content);
        $this->post(route('purchase-orders.start'), ['source' => 'upload', 'file' => $file])
            ->assertRedirect(route('purchase-orders.preview'))->assertSessionHasNoErrors();
        $this->get(route('purchase-orders.preview'))->assertOk()->assertSee('Supplier is missing or unknown')->assertSee('Row 16: unit is unknown');
        $this->assertDatabaseCount('po_imports', 0);
        $data = $this->validData();
        $this->post(route('purchase-orders.confirm'), $data)->assertRedirect(route('purchase-orders.index'))->assertSessionHasNoErrors();
        $import = PoImport::firstOrFail();
        $this->assertSame(hash('sha256', $content), $import->sha256);
        Storage::disk('local')->assertExists($import->stored_path);
        $this->assertSame($content, $this->get(route('purchase-orders.original', $import->purchase_order_id))->streamedContent());
        $file = UploadedFile::fake()->createWithContent('po.csv', $content);
        $this->from(route('purchase-orders.create'))->post(route('purchase-orders.start'), ['source' => 'upload', 'file' => $file])
            ->assertSessionHasErrors('file');
        $this->assertDatabaseCount('purchase_orders', 1);
    }

    public function test_failed_confirmation_rolls_back_supplier_and_po(): void
    {
        $this->post(route('purchase-orders.start'), ['source' => 'manual']);
        $data = $this->validData();
        $second = $data['items'][0];
        $second['new_unit_abbreviation'] = 'other';
        $data['items'][] = $second;
        $this->from(route('purchase-orders.preview'))->post(route('purchase-orders.confirm'), $data)
            ->assertSessionHasErrors('items.1.new_unit_name');
        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseMissing('suppliers', ['name' => 'Example supplier']);
        $this->assertDatabaseMissing('units', ['name' => 'Piece']);
    }

    public function test_failed_uploaded_confirmation_removes_original_copy_and_preserves_preview(): void
    {
        $content = $this->get(route('purchase-orders.template'))->streamedContent();
        $this->post(route('purchase-orders.start'), [
            'source' => 'upload', 'file' => UploadedFile::fake()->createWithContent('po.csv', $content),
        ])->assertSessionHasNoErrors();
        $previewPath = session('po_preview.path');
        $data = $this->validData();
        $second = $data['items'][0];
        $second['new_unit_abbreviation'] = 'other';
        $data['items'][] = $second;

        $this->from(route('purchase-orders.preview'))->post(route('purchase-orders.confirm'), $data)
            ->assertSessionHasErrors('items.1.new_unit_name');
        Storage::disk('local')->assertExists($previewPath);
        $this->assertSame([], Storage::disk('local')->files('purchase-orders'));
        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseCount('po_imports', 0);
    }

    public function test_missing_units_and_unmapped_classification_are_rejected(): void
    {
        $this->post(route('purchase-orders.start'), ['source' => 'manual']);
        $data = $this->validData();
        ClassificationMapping::query()->delete();
        unset($data['items'][0]['new_unit_name'], $data['items'][0]['new_unit_abbreviation']);
        $data['items'][0]['quantity'] = '0';
        $this->from(route('purchase-orders.preview'))->post(route('purchase-orders.confirm'), $data)
            ->assertSessionHasErrors(['items.0.unit_id', 'items.0.quantity']);
        $data['items'][0]['quantity'] = '2';
        $this->from(route('purchase-orders.preview'))->post(route('purchase-orders.confirm'), $data)
            ->assertSessionHasErrors(['items.0.unit_id', 'items.0.classification']);
        $this->assertDatabaseCount('purchase_orders', 0);
    }

    public function test_override_is_recorded_and_supply_can_have_fractional_quantity(): void
    {
        $this->post(route('purchase-orders.start'), ['source' => 'manual']);
        $data = $this->validData();
        $data['items'][0]['classification'] = 'supply';
        $data['items'][0]['quantity'] = '1.5';
        $data['items'][0]['total'] = '7500.00';
        $this->post(route('purchase-orders.confirm'), $data)->assertRedirect(route('purchase-orders.index'))->assertSessionHasNoErrors();
        $line = PurchaseOrder::firstOrFail()->items->first();
        $this->assertSame(ItemClassification::Supply, $line->classification);
        $this->assertTrue($line->classification_overridden);
    }

    public function test_classification_mapping_can_be_managed_from_master_data(): void
    {
        $category = Category::factory()->create();
        $account = ChartOfAccount::factory()->create();
        $this->post(route('master-data.store', ['type' => 'classification-mappings']), [
            'category_id' => $category->id, 'chart_of_account_id' => $account->id, 'classification' => 'property',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $mapping = ClassificationMapping::firstOrFail();
        $this->get(route('master-data.index', ['type' => 'classification-mappings']))->assertOk()->assertSee('Property');
        $this->get(route('master-data.edit', ['type' => 'classification-mappings', 'record' => $mapping->id]))->assertOk();
    }

    public function test_auditor_cannot_start_or_confirm_a_po(): void
    {
        $auditor = User::factory()->create();
        $auditor->assignRole('Auditor');
        $this->actingAs($auditor)->get(route('purchase-orders.index'))->assertOk();
        $this->get(route('purchase-orders.create'))->assertForbidden();
        $this->post(route('purchase-orders.start'), ['source' => 'manual'])->assertForbidden();
        $this->post(route('purchase-orders.confirm'), [])->assertForbidden();
    }

    public function test_expired_preview_files_are_purged_without_touching_originals(): void
    {
        Storage::disk('local')->put('po-previews/old.csv', 'old');
        Storage::disk('local')->put('po-previews/new.csv', 'new');
        Storage::disk('local')->put('purchase-orders/original.csv', 'original');
        touch(Storage::disk('local')->path('po-previews/old.csv'), now()->subDays(2)->timestamp);

        $this->artisan('po:purge-previews')->assertExitCode(0);
        Storage::disk('local')->assertMissing('po-previews/old.csv');
        Storage::disk('local')->assertExists('po-previews/new.csv');
        Storage::disk('local')->assertExists('purchase-orders/original.csv');
    }
}
