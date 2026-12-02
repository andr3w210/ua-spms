<?php

namespace Tests\Feature;

use App\Models\DepreciationEntry;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\PhysicalCount;
use App\Models\PropertyAssignment;
use App\Models\PropertyRecord;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PpeScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_auditor_can_view_ppe_but_cannot_create_documents_or_counts(): void
    {
        $auditor = User::factory()->create();
        $auditor->assignRole('Auditor');
        $record = PropertyRecord::factory()->create(['classification' => 'ppe']);
        $this->actingAs($auditor)->get(route('ppe.index'))->assertOk();
        $this->get(route('ppe.show', $record))->assertOk()->assertSee('Carrying amount');
        $this->get(route('ppe.registry'))->assertOk();
        $this->get(route('ppe.counts.index'))->assertOk();
        $this->get(route('ppe.documents.create', ['type' => 'PAR']))->assertForbidden();
        $this->post(route('ppe.documents.store'), [])->assertForbidden();
        $this->get(route('ppe.counts.create'))->assertForbidden();
        $this->post(route('ppe.counts.store'), [])->assertForbidden();
    }

    public function test_named_roles_have_expected_ppe_screen_access(): void
    {
        foreach ([
            'Admin' => true, 'Supply Officer' => true, 'Property Custodian' => true,
            'Accounting Staff' => false, 'Requesting Officer' => false, 'Department Head/Requesting Officer' => false,
            'Auditor' => false, 'Approving Authority' => false,
        ] as $role => $canCreate) {
            Role::findOrCreate($role);
            $user = User::factory()->create();
            $user->assignRole($role);
            $this->actingAs($user)->get(route('ppe.index'))->assertStatus($role === 'Accounting Staff' ? 403 : 200);
            $this->get(route('ppe.documents.create', ['type' => 'PTR']))->assertStatus($canCreate ? 200 : 403);
            $this->get(route('ppe.counts.create'))->assertStatus($canCreate ? 200 : 403);
        }
    }

    public function test_ledger_uses_only_posted_depreciation_entries(): void
    {
        $auditor = User::factory()->create();
        $auditor->assignRole('Auditor');
        $record = PropertyRecord::factory()->create(['classification' => 'ppe', 'acquisition_cost' => '50000.00']);
        $posted = Document::factory()->create(['type' => 'DEP']);
        DepreciationEntry::factory()->create([
            'property_record_id' => $record->id, 'document_id' => $posted->id,
            'period' => '2026-01-01', 'amount' => '1000.25',
        ]);
        $posted->update(['status' => 'posted', 'posted_at' => now()]);
        DepreciationEntry::factory()->create([
            'property_record_id' => $record->id, 'period' => '2026-02-01', 'amount' => '250.00',
        ]);
        $this->actingAs($auditor)->get(route('ppe.show', $record))
            ->assertOk()->assertSee('1000.25')->assertSee('48999.75')->assertDontSee('250.00');
    }

    public function test_surplus_form_escapes_restored_input_in_alpine_data(): void
    {
        $officer = User::factory()->create();
        $officer->assignRole('Property Custodian');
        $fund = Fund::factory()->create();
        $employee = Employee::factory()->create();
        $this->actingAs($officer)->withSession(['_old_input' => [
            'surpluses' => [['evidence' => "' x-on:click='alert(1)"]],
        ]])->get(route('ppe.counts.create', ['fund_id' => $fund->id, 'office_id' => $employee->office_id]))
            ->assertOk()->assertSee('\u0027', false)->assertDontSee("' x-on:click='alert(1)", false);
    }

    public function test_officer_can_post_par_and_view_the_registry(): void
    {
        $officer = User::factory()->create();
        $officer->assignRole('Supply Officer');
        $issuer = Employee::factory()->create();
        $receiver = Employee::factory()->create();
        $record = PropertyRecord::factory()->create(['classification' => 'ppe', 'status' => 'available']);
        PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $issuer->id,
            'office_id' => $issuer->office_id, 'assigned_at' => '2025-01-01',
        ]);
        $this->actingAs($officer)->get(route('ppe.documents.create', ['type' => 'PAR']))->assertOk()->assertSee($record->property_number);
        $response = $this->post(route('ppe.documents.store'), [
            'type' => 'PAR', 'document_date' => '2026-01-02', 'fund_id' => $record->fund_id,
            'office_id' => $receiver->office_id, 'responsibility_center_code' => 'RC-01',
            'issued_by' => $issuer->id, 'received_by' => $receiver->id, 'records' => [$record->id],
        ]);
        $response->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('issued', $record->fresh()->status);
        $this->get(route('ppe.registry'))->assertOk()->assertSee($record->property_number);
        $this->get($response->headers->get('Location'))->assertOk()->assertSee($record->property_number);

        $transfer = $this->post(route('ppe.documents.store'), [
            'type' => 'PTR', 'document_date' => '2026-01-03', 'fund_id' => $record->fund_id,
            'office_id' => $issuer->office_id, 'responsibility_center_code' => 'RC-01',
            'issued_by' => $receiver->id, 'received_by' => $receiver->id, 'records' => [$record->id],
        ]);
        $transfer->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($issuer->office_id, $record->fresh()->currentAssignment->office_id);
        $this->get($transfer->headers->get('Location'))->assertOk()->assertSee($record->property_number);
        $returned = $this->post(route('ppe.documents.store'), [
            'type' => 'RRPPE', 'document_date' => '2026-01-04', 'fund_id' => $record->fund_id,
            'office_id' => $issuer->office_id, 'responsibility_center_code' => 'RC-01',
            'issued_by' => $receiver->id, 'received_by' => $issuer->id, 'records' => [$record->id],
        ]);
        $returned->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('available', $record->fresh()->status);
        $returnDocument = $record->fresh()->currentAssignment->document;
        $this->post(route('ppe.documents.reverse', $returnDocument), [
            'document_date' => '2026-01-05', 'reason' => 'Correct return', 'signatory_id' => $issuer->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('issued', $record->fresh()->status);
    }

    public function test_officer_prepares_count_and_distinct_approver_approves_it(): void
    {
        $officer = User::factory()->create();
        $officer->assignRole('Property Custodian');
        $approver = User::factory()->create();
        $approver->assignRole('Approving Authority');
        Employee::factory()->create(['user_id' => $approver->id]);
        $counter = Employee::factory()->create();
        $fund = Fund::factory()->create();
        $record = PropertyRecord::factory()->create(['classification' => 'ppe', 'status' => 'issued', 'fund_id' => $fund->id]);
        $assignment = PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'employee_id' => $counter->id,
            'office_id' => $counter->office_id, 'assigned_at' => '2025-01-01',
        ]);
        $this->actingAs($officer)->get(route('ppe.counts.create', ['fund_id' => $fund->id, 'office_id' => $counter->office_id]))
            ->assertOk()->assertSee($record->property_number)->assertSee('Add surplus');
        $response = $this->post(route('ppe.counts.store'), [
            'count_date' => '2026-01-02', 'fund_id' => $fund->id, 'office_id' => $counter->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $counter->id,
            'items' => [['property_record_id' => $record->id, 'assignment_id' => $assignment->id, 'found' => '0']],
        ]);
        $response->assertSessionHasNoErrors()->assertRedirect();
        $count = PhysicalCount::whereHas('document', fn ($query) => $query->where('type', 'RPCPPE'))->sole();
        $this->get(route('ppe.counts.show', $count))->assertOk()->assertSee('Missing / -1');
        $this->post(route('ppe.counts.submit', $count))->assertSessionHasNoErrors();
        $this->post(route('ppe.counts.approve', $count), ['adjustment_date' => '2026-01-03'])->assertForbidden();
        $this->actingAs($approver)->post(route('ppe.counts.approve', $count), ['adjustment_date' => '2026-01-03'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('missing', $record->fresh()->status);
        $this->actingAs($officer)->post(route('ppe.counts.reverse-adjustment', $count), [
            'document_date' => '2026-01-04', 'reason' => 'Found', 'signatory_id' => $counter->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('issued', $record->fresh()->status);
    }
}
