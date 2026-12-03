<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('Admin');

        return $user;
    }

    private function settings(): array
    {
        return [
            'entity_name' => 'University of Antique',
            'semi_expendable_low_value_max' => '5000.00',
            'ppe_min' => '50000.00',
            'depreciation_residual_percent' => '5',
            'semi_property_number_format' => 'SEMI-YEAR-SERIAL',
            'ppe_property_number_format' => 'PPE-YEAR-SERIAL',
            'property_label_size' => '50x25',
        ];
    }

    public function test_admin_can_view_and_update_settings(): void
    {
        $this->actingAs($this->admin())->get(route('settings.edit'))->assertOk();
        $settings = $this->settings();
        $settings['entity_name'] = 'Test entity';
        $this->put(route('settings.update'), $settings)->assertRedirect(route('settings.edit'));
        $this->assertDatabaseHas('settings', ['key' => 'entity_name', 'value' => 'Test entity']);
        $setting = Setting::where('key', 'entity_name')->firstOrFail();
        $this->assertDatabaseHas('activity_log', ['subject_type' => Setting::class, 'subject_id' => $setting->id, 'event' => 'updated']);
    }

    public function test_invalid_settings_are_rejected_without_partial_changes(): void
    {
        $settings = $this->settings();
        $settings['entity_name'] = 'Should not save';
        $settings['ppe_min'] = '5000';
        $settings['semi_property_number_format'] = 'SEMI-SERIAL';
        $this->actingAs($this->admin())->put(route('settings.update'), $settings)
            ->assertSessionHasErrors(['ppe_min', 'semi_property_number_format']);
        $this->assertDatabaseHas('settings', ['key' => 'entity_name', 'value' => 'University of Antique']);
    }

    public function test_officers_cannot_update_settings(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Supply Officer');
        $this->actingAs($user)->put(route('settings.update'), $this->settings())->assertForbidden();
    }

    public function test_scheduler_actor_must_be_an_eligible_supply_office_user(): void
    {
        $this->actingAs($this->admin());
        foreach (['Admin', 'Supply Officer', 'Property Custodian', 'Accounting Staff', 'Auditor', 'Approving Authority'] as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);
            Employee::factory()->create(['user_id' => $user->id]);
            $payload = $this->settings();
            $payload['depreciation_actor_user_id'] = $user->id;
            config(['spms.accounting_enabled' => false]);
            $disabledResponse = $this->put(route('settings.update'), $payload);
            $allowedSupplyRole = in_array($role, ['Admin', 'Supply Officer', 'Property Custodian'], true);
            if ($allowedSupplyRole) {
                $disabledResponse->assertSessionHasNoErrors();
            } else {
                $disabledResponse->assertSessionHasErrors('depreciation_actor_user_id');
            }
            config(['spms.accounting_enabled' => true]);
            $response = $this->put(route('settings.update'), $payload);
            if ($allowedSupplyRole || $role === 'Accounting Staff') {
                $response->assertSessionHasNoErrors();
                $this->assertDatabaseHas('settings', ['key' => 'depreciation_actor_user_id', 'value' => (string) $user->id]);
            } else {
                $response->assertSessionHasErrors('depreciation_actor_user_id');
            }
        }
    }

    public function test_accounting_scheduler_actor_picker_is_flagged(): void
    {
        $accountingUser = User::factory()->create(['name' => 'Accounting User', 'email' => 'accounting@example.test']);
        $accountingUser->assignRole('Accounting Staff');
        Employee::factory()->create(['user_id' => $accountingUser->id]);
        $this->actingAs($this->admin());

        config(['spms.accounting_enabled' => false]);
        $this->get(route('settings.edit'))->assertOk()->assertDontSee('Accounting User');

        config(['spms.accounting_enabled' => true]);
        $this->get(route('settings.edit'))->assertOk()->assertSee('Accounting User');
    }
}
