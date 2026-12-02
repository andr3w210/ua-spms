<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\Employee;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_officer_can_create_edit_and_archive_each_master_type(): void
    {
        $this->actingAs($this->userWithRole('Supply Officer'));
        $campus = Campus::factory()->create();
        $office = Office::factory()->create();
        $data = [
            'campuses' => ['name' => 'New campus', 'address' => 'Antique'],
            'offices' => ['campus_id' => $campus->id, 'name' => 'New office', 'responsibility_center_code' => 'RC-1'],
            'employees' => ['office_id' => $office->id, 'employee_number' => 'EMP-01', 'name' => 'Test employee'],
            'suppliers' => ['name' => 'New supplier'],
            'funds' => ['code' => 'F-01', 'name' => 'New fund', 'fund_cluster' => '01'],
            'accounts' => ['code' => 'TEST-01', 'name' => 'New account'],
            'units' => ['name' => 'Test unit', 'abbreviation' => 'tst'],
            'categories' => ['name' => 'Test category', 'type' => 'property'],
        ];
        $tables = ['accounts' => 'chart_of_accounts'];

        foreach ($data as $type => $attributes) {
            $table = $tables[$type] ?? $type;
            $this->get(route('master-data.index', ['type' => $type]))->assertOk();
            $this->get(route('master-data.create', ['type' => $type]))->assertOk();
            $this->post(route('master-data.store', ['type' => $type]), $attributes)->assertRedirect(route('master-data.index', ['type' => $type]));
            $this->assertDatabaseHas($table, ['name' => $attributes['name']]);
            $id = \DB::table($table)->where('name', $attributes['name'])->value('id');
            $this->get(route('master-data.edit', ['type' => $type, 'record' => $id]))->assertOk();
            $attributes['name'] .= ' updated';
            $this->put(route('master-data.update', ['type' => $type, 'record' => $id]), $attributes)->assertRedirect();
            $this->assertDatabaseHas($table, ['id' => $id, 'name' => $attributes['name']]);
            $this->delete(route('master-data.destroy', ['type' => $type, 'record' => $id]))->assertRedirect();
            $this->assertSoftDeleted($table, ['id' => $id]);
        }
    }

    public function test_auditor_and_other_readers_cannot_change_master_data(): void
    {
        $campus = Campus::factory()->create();
        foreach (['Auditor', 'Requesting Officer', 'Approving Authority'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->get(route('master-data.index', ['type' => 'campuses']))->assertOk()->assertDontSee('Add record');
            $this->post(route('master-data.store', ['type' => 'campuses']), ['name' => 'Not allowed'])->assertForbidden();
            $this->put(route('master-data.update', ['type' => 'campuses', 'record' => $campus->id]), ['name' => 'Changed'])->assertForbidden();
            $this->delete(route('master-data.destroy', ['type' => 'campuses', 'record' => $campus->id]))->assertForbidden();
            $this->get(route('settings.edit'))->assertForbidden();
        }

        $this->assertDatabaseMissing('campuses', ['name' => 'Not allowed']);
        $this->assertDatabaseHas('campuses', ['id' => $campus->id, 'name' => $campus->name, 'deleted_at' => null]);
    }

    public function test_disabled_accounting_accounts_are_hidden_without_destroying_existing_employee_links(): void
    {
        $admin = $this->userWithRole('Admin');
        $accountant = $this->userWithRole('Accounting Staff');
        $employee = Employee::factory()->create(['user_id' => $accountant->id]);
        $data = ['office_id' => $employee->office_id, 'employee_number' => $employee->employee_number,
            'name' => 'Updated employee'];
        $this->actingAs($admin)->get(route('master-data.create', ['type' => 'employees']))
            ->assertOk()->assertDontSee($accountant->email);
        $this->put(route('master-data.update', ['type' => 'employees', 'record' => $employee->id]), $data)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($accountant->id, $employee->fresh()->user_id);
        $unlinked = $this->userWithRole('Accounting Staff');
        $data['employee_number'] = 'NEW-ACCOUNTING';
        $data['user_id'] = $unlinked->id;
        $this->post(route('master-data.store', ['type' => 'employees']), $data)->assertSessionHasErrors('user_id');
        config(['spms.accounting_enabled' => true]);
        $this->get(route('master-data.create', ['type' => 'employees']))->assertSee($unlinked->email);
    }

    public function test_property_custodian_can_edit_but_unassigned_users_cannot_view(): void
    {
        $campus = Campus::factory()->create();
        $this->actingAs($this->userWithRole('Property Custodian'))
            ->put(route('master-data.update', ['type' => 'campuses', 'record' => $campus->id]), ['name' => 'Updated'])
            ->assertRedirect();
        $this->actingAs(User::factory()->create())
            ->get(route('master-data.index', ['type' => 'campuses']))->assertForbidden();
    }

    public function test_master_data_validates_unique_and_active_references(): void
    {
        $this->actingAs($this->userWithRole('Admin'));
        $campus = Campus::factory()->create();
        $this->post(route('master-data.store', ['type' => 'campuses']), ['name' => $campus->name])
            ->assertSessionHasErrors('name');
        $campus->delete();
        $this->post(route('master-data.store', ['type' => 'offices']), ['name' => 'Office', 'campus_id' => $campus->id])
            ->assertSessionHasErrors('campus_id');
        $this->post(route('master-data.store', ['type' => 'offices']), ['name' => 'Office', 'campus_id' => ['invalid']])
            ->assertSessionHasErrors('campus_id');
        $this->get(route('master-data.index', ['type' => 'invalid']))->assertNotFound();
    }

    public function test_only_admin_can_link_an_employee_to_a_user(): void
    {
        $office = Office::factory()->create();
        $linkedUser = User::factory()->create();
        $employee = ['office_id' => $office->id, 'employee_number' => 'EMP-LINK', 'name' => 'Linked employee', 'user_id' => $linkedUser->id];

        $this->actingAs($this->userWithRole('Supply Officer'))
            ->post(route('master-data.store', ['type' => 'employees']), $employee)
            ->assertSessionHasErrors('user_id');
        $this->assertDatabaseMissing('employees', ['employee_number' => 'EMP-LINK']);

        $this->actingAs($this->userWithRole('Admin'))
            ->post(route('master-data.store', ['type' => 'employees']), $employee)
            ->assertRedirect();
        $this->assertDatabaseHas('employees', ['employee_number' => 'EMP-LINK', 'user_id' => $linkedUser->id]);
    }

    public function test_linked_user_cannot_delete_their_account(): void
    {
        $user = User::factory()->create();
        $employee = Employee::factory()->create(['user_id' => $user->id]);
        $employee->delete();

        $this->actingAs($user)->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_archiving_parent_with_active_children_is_rejected(): void
    {
        $office = Office::factory()->create();
        $this->actingAs($this->userWithRole('Admin'))
            ->from(route('master-data.index', ['type' => 'campuses']))
            ->delete(route('master-data.destroy', ['type' => 'campuses', 'record' => $office->campus_id]))
            ->assertSessionHasErrors('record');
        $this->assertDatabaseHas('campuses', ['id' => $office->campus_id, 'deleted_at' => null]);
    }

    public function test_changes_are_audited(): void
    {
        $user = $this->userWithRole('Admin');
        $this->actingAs($user)->post(route('master-data.store', ['type' => 'campuses']), ['name' => 'Audit campus']);
        $campus = Campus::where('name', 'Audit campus')->firstOrFail();
        $this->assertDatabaseHas('activity_log', ['subject_type' => Campus::class, 'subject_id' => $campus->id, 'causer_id' => $user->id, 'event' => 'created']);
    }
}
