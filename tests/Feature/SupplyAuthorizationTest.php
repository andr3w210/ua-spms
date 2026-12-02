<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Iar;
use App\Models\Item;
use App\Models\Office;
use App\Models\PropertyRecord;
use App\Models\PurchaseOrder;
use App\Models\Ris;
use App\Models\User;
use App\Services\RisService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SupplyAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_role_abilities_are_distinct(): void
    {
        $ris = Ris::factory()->create();
        $iar = Iar::factory()->create();
        $approverId = User::factory()->create()->id;
        $ris->update(['approved_by_user_id' => $approverId]);
        $matrix = [
            'Admin' => [true, true, true, false, false, true],
            'Supply Officer' => [true, true, true, false, true, true],
            'Property Custodian' => [false, false, false, false, false, false],
            'Accounting Staff' => [false, false, false, false, false, false],
            'Requesting Officer' => [false, true, true, false, false, false],
            'Department Head/Requesting Officer' => [false, true, true, false, false, false],
            'Auditor' => [false, false, false, false, false, false],
            'Approving Authority' => [false, false, false, true, false, false],
        ];
        foreach ($matrix as $role => [$iarCreate, $risCreate, $submit, $approve, $issue, $reverse]) {
            Role::findOrCreate($role);
            $user = User::factory()->create();
            $user->assignRole($role);
            Employee::factory()->create(['user_id' => $user->id, 'office_id' => $ris->document->office_id]);
            $gate = Gate::forUser($user);
            $this->assertSame($role !== 'Accounting Staff', $gate->allows('view', $iar), $role);
            $this->assertSame($role !== 'Accounting Staff', $gate->allows('view', $ris), $role);
            foreach (['create', 'submit', 'accept', 'post', 'reverse'] as $ability) {
                $this->assertSame($iarCreate, $gate->allows($ability, $ability === 'create' ? Iar::class : $iar), "$role IAR $ability");
            }

            $this->assertSame($risCreate, $gate->allows('create', Ris::class), "$role RIS create");
            $this->assertSame($submit, $gate->allows('submit', $ris), "$role RIS submit");
            $this->assertSame($approve, $gate->allows('approve', $ris), "$role RIS approve");
            $this->assertSame($issue, $gate->allows('issue', $ris), "$role RIS issue");
            $this->assertSame($reverse, $gate->allows('reverse', $ris), "$role RIS reverse");
        }
    }

    public function test_accounting_flag_enables_read_and_depreciation_without_supply_writes(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Accounting Staff');
        foreach (['viewAny', 'create', 'approve', 'issue', 'post', 'manageDepreciation'] as $ability) {
            $user->givePermissionTo(Permission::findOrCreate($ability));
        }
        $gate = Gate::forUser($user);
        $ris = Ris::factory()->create();
        foreach ([false, true] as $enabled) {
            config(['spms.accounting_enabled' => $enabled]);
            $this->assertSame($enabled, $gate->allows('viewAny', Iar::class));
            $this->assertSame($enabled, $gate->allows('viewAny', PurchaseOrder::class));
            $this->assertSame($enabled, $gate->allows('viewAny', PropertyRecord::class));
            $this->assertFalse($gate->allows('create', Iar::class));
            $this->assertFalse($gate->allows('post', Iar::factory()->create()));
            $this->assertFalse($gate->allows('approve', $ris));
            $this->assertFalse($gate->allows('issue', $ris));
            $this->assertSame($enabled, $gate->allows('manageDepreciation', PropertyRecord::class));
            $this->assertFalse($gate->allows('create', PurchaseOrder::class), 'Accounting cannot import POs.');
            $this->assertFalse($gate->allows('create', Iar::class), 'Accounting cannot create IARs.');
            $this->assertFalse($gate->allows('create', Ris::class), 'Accounting cannot create or issue RIS.');
            $this->assertFalse($gate->allows('approve', $ris), 'Accounting cannot approve RIS.');
            $this->assertFalse($gate->allows('issue', $ris), 'Accounting cannot issue RIS.');
            $this->assertFalse($gate->allows('create', \App\Models\Disposal::class), 'Accounting cannot create disposal documents.');
            $this->assertFalse($gate->allows('approve', \App\Models\Disposal::class), 'Accounting cannot approve disposal documents.');
            $this->actingAs($user)->get(route('dashboard'))->assertStatus($enabled ? 200 : 403);
            $this->get(route('ppe.index'))->assertStatus($enabled ? 200 : 403);
            if ($enabled) {
                $this->get(route('ppe.depreciation.schedule'))->assertOk();
                $this->assertStringContainsString('Property, plant and equipment', view('layouts.sidebar')->render());
            }
            $this->post(route('ris.store'), [])->assertForbidden();
        }
    }

    public function test_requester_is_restricted_to_their_linked_office(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Requesting Officer');
        $employee = Employee::factory()->create(['user_id' => $user->id]);
        $otherOffice = Office::factory()->create();
        $data = [
            'document_date' => '2026-01-02', 'fund_id' => Fund::factory()->create()->id,
            'office_id' => $otherOffice->id, 'responsibility_center_code' => 'RC-01', 'purpose' => 'Office use',
            'requested_by' => $employee->id, 'approved_by' => $employee->id,
            'issued_by' => $employee->id, 'received_by' => $employee->id,
            'items' => [['item_id' => Item::factory()->create()->id, 'quantity_requested' => '1']],
        ];
        $this->actingAs($user)->get(route('ris.create'))->assertOk()->assertDontSee($otherOffice->name);
        $this->post(route('ris.store'), $data)->assertForbidden();
        $ris = Ris::factory()->create(['document_id' => Document::factory()->create(['office_id' => $otherOffice->id])->id]);
        $this->post(route('ris.advance', $ris), ['status' => 'submitted'])->assertForbidden();
        $data['office_id'] = $employee->office_id;
        $this->post(route('ris.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_approver_and_issuer_must_match_signatories_and_be_distinct(): void
    {
        $user = User::factory()->create();
        $user->assignRole(['Supply Officer', 'Approving Authority']);
        $employee = Employee::factory()->create(['user_id' => $user->id]);
        $other = Employee::factory()->create();
        $service = app(RisService::class);
        $ris = $service->create([
            'document_date' => '2026-01-02', 'fund_id' => Fund::factory()->create()->id,
            'office_id' => $employee->office_id, 'responsibility_center_code' => 'RC-01', 'purpose' => 'Office use',
            'requested_by' => $employee->id, 'approved_by' => $other->id,
            'issued_by' => $employee->id, 'received_by' => $employee->id,
            'items' => [['item_id' => Item::factory()->create()->id, 'quantity_requested' => '1']],
        ], $user);
        $service->advance($ris, 'submitted', $user);
        try {
            $service->advance($ris, 'approved', $user);
            $this->fail('A user approved for a different signatory.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('signatory', $exception->errors());
        }
        $ris->document->signatories()->where('role', 'approved_by')->firstOrFail()->update(['employee_id' => $employee->id]);
        $service->advance($ris, 'approved', $user);
        $this->expectException(AuthorizationException::class);
        $service->issue($ris, [$ris->items()->firstOrFail()->id => '1'], $user);
    }
}
