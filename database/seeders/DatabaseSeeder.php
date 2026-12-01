<?php

namespace Database\Seeders;

use App\Models\Campus;
use App\Models\ChartOfAccount;
use App\Models\Office;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $oldRole = Role::where('name', 'Department Head/Requesting Officer')->where('guard_name', 'web')->first();
        $newRole = Role::where('name', 'Requesting Officer')->where('guard_name', 'web')->first();
        if ($oldRole && $newRole) {
            throw new \RuntimeException('Both requesting officer roles exist; reconcile their assignments before seeding.');
        }
        if ($oldRole) {
            $oldRole->update(['name' => 'Requesting Officer']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        foreach (['Admin', 'Supply Officer', 'Property Custodian', 'Accounting Staff', 'Requesting Officer', 'Auditor', 'Approving Authority'] as $name) {
            Role::findOrCreate($name, 'web');
        }

        $campus = Campus::firstOrCreate(['name' => 'Sibalom Main Campus']);
        foreach ([
            'Supply Office', 'Accounting Office', 'Office of the President',
            'College of Arts and Sciences', 'College of Management and Governance',
        ] as $name) {
            Office::firstOrCreate(['campus_id' => $campus->id, 'name' => $name]);
        }

        // Examples require confirmation against the university's current UACS chart.
        foreach ([
            ['code' => '5-02-03-010', 'name' => 'Office Supplies Expenses'],
            ['code' => '1-06-07-010', 'name' => 'Furniture and Fixtures'],
        ] as $account) {
            ChartOfAccount::firstOrCreate(['code' => $account['code']], ['name' => $account['name']]);
        }

        foreach ([
            'entity_name' => 'University of Antique',
            'semi_expendable_low_value_max' => '5000.00',
            'ppe_min' => '50000.00',
            'depreciation_residual_percent' => '5',
            'semi_property_number_format' => 'SEMI-YEAR-SERIAL',
            'ppe_property_number_format' => 'PPE-YEAR-SERIAL',
        ] as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value]);
        }

        $email = config('spms.admin_email');
        $password = config('spms.admin_password');
        if ($email && $password) {
            $user = User::where('email', $email)->first();
            if ($user && ! $user->hasRole('Admin')) {
                throw new \RuntimeException('The configured admin email belongs to an existing non-admin user.');
            }
            if (! $user) {
                $user = User::create(['email' => $email, 'name' => 'Administrator', 'password' => $password]);
                $user->assignRole('Admin');
            }
        } else {
            $this->command?->warn('Admin not seeded: set SPMS_ADMIN_EMAIL and SPMS_ADMIN_PASSWORD locally.');
        }
    }
}
