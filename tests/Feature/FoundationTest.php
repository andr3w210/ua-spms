<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\ClassificationMapping;
use App\Models\DepreciationEntry;
use App\Models\Disposal;
use App\Models\DisposalItem;
use App\Models\Document;
use App\Models\DocumentSequence;
use App\Models\DocumentSignatory;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Iar;
use App\Models\IarItem;
use App\Models\Item;
use App\Models\Office;
use App\Models\PhysicalCount;
use App\Models\PhysicalCountItem;
use App\Models\PoImport;
use App\Models\PropertyAssignment;
use App\Models\PropertyNumberSequence;
use App\Models\PropertyRecord;
use App\Models\PropertyTransfer;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Ris;
use App\Models\RisItem;
use App\Models\Setting;
use App\Models\StockAllocation;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_factories_create_records_and_relations(): void
    {
        foreach ([
            Campus::class, Office::class, Employee::class, Supplier::class, Fund::class,
            ChartOfAccount::class, Unit::class, Category::class, Item::class,
            Document::class, DocumentSignatory::class, Iar::class, IarItem::class,
            Ris::class, RisItem::class, StockMovement::class, PropertyRecord::class,
            PropertyAssignment::class, PropertyTransfer::class, Disposal::class,
            DisposalItem::class, PhysicalCount::class, PhysicalCountItem::class, Setting::class,
            ClassificationMapping::class, PurchaseOrder::class, PurchaseOrderItem::class,
            PoImport::class, StockAllocation::class, DocumentSequence::class,
            PropertyNumberSequence::class, DepreciationEntry::class,
        ] as $model) {
            $this->assertTrue($model::factory()->create()->exists, $model);
        }

        $assignment = PropertyAssignment::factory()->create();
        $this->assertNotNull($assignment->propertyRecord);
        $this->assertNotNull($assignment->employee);
        $this->assertNotNull($assignment->document);
        $this->assertNotNull(RisItem::factory()->create()->ris);
    }

    public function test_seed_is_repeatable_and_admin_can_see_sidebar(): void
    {
        config(['spms.admin_email' => 'admin@example.test', 'spms.admin_password' => 'a-strong-test-password']);
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@example.test')->firstOrFail();
        $this->assertTrue($admin->hasRole('Admin'));
        $this->assertSame(7, Role::count());
        $this->assertDatabaseHas('roles', ['name' => 'Requesting Officer']);
        $this->assertDatabaseHas('settings', ['key' => 'semi_expendable_low_value_max', 'value' => '5000.00']);
        $this->assertDatabaseHas('settings', ['key' => 'semi_property_number_format', 'value' => 'SEMI-YEAR-SERIAL']);
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Users and roles');
    }

    public function test_legacy_requesting_officer_role_keeps_its_assignments(): void
    {
        $legacy = Role::findOrCreate('Department Head/Requesting Officer', 'web');
        $user = User::factory()->create();
        $user->assignRole($legacy);

        $this->seed(DatabaseSeeder::class);

        $this->assertTrue($user->fresh()->hasRole('Requesting Officer'));
        $this->assertDatabaseMissing('roles', ['name' => 'Department Head/Requesting Officer']);
    }

    public function test_purchase_order_line_can_be_traced_to_iar(): void
    {
        $line = PurchaseOrderItem::factory()->create();
        $iar = Iar::factory()->create(['purchase_order_id' => $line->purchase_order_id]);
        $iarItem = IarItem::factory()->create(['iar_id' => $iar->id, 'purchase_order_item_id' => $line->id]);

        $this->assertTrue($iarItem->purchaseOrderItem->is($line));
        $this->assertTrue($iar->purchaseOrder->is($line->purchaseOrder));
        $this->assertTrue($line->purchaseOrder->document->purchaseOrder->is($line->purchaseOrder));
    }

    public function test_duplicate_po_number_is_rejected_by_database(): void
    {
        $po = PurchaseOrder::factory()->create();
        $this->expectException(QueryException::class);
        PurchaseOrder::factory()->create(['po_number' => $po->po_number]);
    }

    public function test_duplicate_import_hash_is_rejected_by_database(): void
    {
        $import = PoImport::factory()->create();
        $this->expectException(QueryException::class);
        PoImport::factory()->create(['sha256' => $import->sha256]);
    }

    public function test_seed_does_not_elevate_an_existing_user(): void
    {
        $user = User::factory()->create();
        config(['spms.admin_email' => $user->email, 'spms.admin_password' => 'a-strong-test-password']);
        $this->expectException(\RuntimeException::class);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_property_soft_deletion_is_audited_and_passwords_are_not_logged(): void
    {
        $user = User::factory()->create();
        $property = PropertyRecord::factory()->create();
        $assignment = PropertyAssignment::factory()->create(['property_record_id' => $property->id]);
        $property->delete();

        $this->assertSoftDeleted($property);
        $this->assertNotNull($assignment->fresh()->propertyRecord);
        $this->assertDatabaseHas('activity_log', ['subject_type' => PropertyRecord::class, 'subject_id' => $property->id, 'event' => 'deleted']);
        $activity = Activity::query()->where('subject_type', User::class)->where('subject_id', $user->id)->firstOrFail();
        $this->assertStringNotContainsString('password', $activity->attribute_changes->toJson());
    }
}
