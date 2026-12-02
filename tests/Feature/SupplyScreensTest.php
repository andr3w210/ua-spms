<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Iar;
use App\Models\Office;
use App\Models\PhysicalCount;
use App\Models\PurchaseOrderItem;
use App\Models\Ris;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplyScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_supply_officer_can_view_receiving_and_issue_screens(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Supply Officer');
        $line = PurchaseOrderItem::factory()->create();
        $iar = Iar::factory()->create();
        $ris = Ris::factory()->create();
        $count = PhysicalCount::factory()->create();
        $count->document->update(['type' => 'RPCI']);
        $this->actingAs($user)->get(route('iars.index'))->assertOk();
        $this->get(route('iars.create', ['purchase_order' => $line->purchase_order_id]))->assertOk()->assertSee($line->description);
        $this->get(route('iars.show', $iar))->assertOk();
        $this->get(route('ris.index'))->assertOk();
        $this->get(route('ris.create'))->assertOk();
        $this->get(route('ris.show', $ris))->assertOk();
        $this->get(route('physical-counts.index'))->assertOk();
        $this->get(route('physical-counts.create'))->assertOk();
        $this->get(route('physical-counts.show', $count))->assertOk();
        $this->get(route('reports.stock-card'))->assertOk();
        $this->get(route('reports.supplies-ledger'))->assertOk();
        $this->get(route('reports.rsmi'))->assertOk();
    }

    public function test_auditor_can_view_but_cannot_create_or_advance_documents(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Auditor');
        $iar = Iar::factory()->create();
        $ris = Ris::factory()->create();
        $this->actingAs($user)->get(route('iars.index'))->assertOk();
        $this->get(route('ris.index'))->assertOk();
        $this->get(route('iars.create'))->assertForbidden();
        $this->get(route('ris.create'))->assertForbidden();
        $this->get(route('physical-counts.create'))->assertForbidden();
        $this->post(route('iars.advance', $iar), ['status' => 'for_inspection'])->assertForbidden();
        $this->post(route('ris.advance', $ris), ['status' => 'submitted'])->assertForbidden();
    }

    public function test_officer_can_receive_and_issue_from_the_screens(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Supply Officer');
        $this->actingAs($user);
        $line = PurchaseOrderItem::factory()->create(['quantity' => 3]);
        $employee = Employee::factory()->create(['user_id' => $user->id]);
        $approver = User::factory()->create();
        $approver->assignRole('Approving Authority');
        $approverEmployee = Employee::factory()->create(['user_id' => $approver->id]);
        $office = Office::factory()->create();
        $this->post(route('iars.store'), [
            'purchase_order_id' => $line->purchase_order_id, 'document_date' => '2026-01-01',
            'office_id' => $office->id, 'responsibility_center_code' => 'RC-01',
            'inspector_id' => $employee->id, 'receiver_id' => $employee->id,
            'items' => [['purchase_order_item_id' => $line->id, 'quantity' => '2', 'new_stock_number' => 'ST-HTTP']],
        ])->assertSessionHasNoErrors();
        $iar = Iar::firstOrFail();
        foreach (['for_inspection', 'accepted', 'posted'] as $status) {
            $this->post(route('iars.advance', $iar), ['status' => $status])->assertSessionHasNoErrors();
        }
        $this->assertSame('2.000', $line->fresh()->quantity_received);
        $this->assertDatabaseHas('activity_log', ['subject_type' => Document::class, 'subject_id' => $iar->document_id, 'event' => 'updated', 'causer_id' => $user->id]);
        $this->post(route('ris.store'), [
            'document_date' => '2026-01-02', 'fund_id' => $line->purchaseOrder->fund_id, 'office_id' => $office->id,
            'responsibility_center_code' => 'RC-01', 'purpose' => 'Office use',
            'requested_by' => $employee->id, 'approved_by' => $approverEmployee->id,
            'issued_by' => $employee->id, 'received_by' => $employee->id,
            'items' => [['item_id' => $line->fresh()->item_id, 'quantity_requested' => '2']],
        ])->assertSessionHasNoErrors();
        $ris = Ris::firstOrFail();
        $this->post(route('ris.advance', $ris), ['status' => 'submitted'])->assertSessionHasNoErrors();
        $this->actingAs($approver);
        $this->post(route('ris.advance', $ris), ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->actingAs($user);
        $risLine = $ris->items()->firstOrFail();
        $this->post(route('ris.issue', $ris), ['quantities' => [$risLine->id => '1']])->assertSessionHasNoErrors();
        $this->get(route('ris.show', $ris))->assertOk()->assertSee('Shortfall');
        $this->get(route('reports.supplies-ledger', [
            'fund_id' => $line->purchaseOrder->fund_id, 'item_id' => $line->fresh()->item_id,
            'from' => '2026-01-01', 'to' => '2026-01-02',
        ]))->assertOk()->assertSee('Closing quantity: 1.000');
    }
}
