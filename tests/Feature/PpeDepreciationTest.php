<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DepreciationEntry;
use App\Models\DepreciationReversal;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Item;
use App\Models\PropertyAssignment;
use App\Models\PropertyRecord;
use App\Models\Setting;
use App\Models\User;
use App\Services\DepreciationService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class PpeDepreciationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-03-10 12:00:00', 'Asia/Manila'));
    }

    private function actor(string $role = 'Supply Officer'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        Employee::factory()->create(['user_id' => $user->id]);

        return $user;
    }

    private function asset(string $status = 'available', string $cost = '1200.00'): PropertyRecord
    {
        $category = Category::factory()->create(['useful_life_months' => 12]);
        $item = Item::factory()->create(['category_id' => $category->id]);
        $record = PropertyRecord::factory()->create([
            'item_id' => $item->id, 'classification' => 'ppe', 'status' => $status,
            'acquisition_date' => '2025-01-01', 'acquisition_cost' => $cost,
        ]);
        $document = Document::factory()->create(['fund_id' => $record->fund_id]);
        PropertyAssignment::factory()->create([
            'property_record_id' => $record->id, 'document_id' => $document->id, 'assigned_at' => '2025-01-01',
            'office_id' => $document->office_id,
        ]);
        $document->update(['status' => 'posted', 'posted_at' => now()]);

        return $record;
    }

    public function test_activation_snapshots_estimates_and_monthly_catch_up_is_idempotent(): void
    {
        $actor = $this->actor();
        $record = $this->asset();
        $service = app(DepreciationService::class);
        $service->activate($record, '2025-01-16', $actor);
        $record->refresh();
        $this->assertSame('60.00', $record->residual_value);
        $record->item->category->update(['useful_life_months' => 24]);
        Setting::where('key', 'depreciation_residual_percent')->firstOrFail()->update(['value' => '10']);
        $result = $service->postThrough(CarbonImmutable::parse('2025-03-01'), $actor);
        $this->assertSame(2, $result['posted']);
        $this->assertSame(['2025-02-01', '2025-03-01'], $record->depreciationEntries()->orderBy('period')->get()->map(fn ($entry) => $entry->period->toDateString())->all());
        $this->assertSame(['95.00', '95.00'], $record->depreciationEntries()->orderBy('period')->pluck('amount')->map(fn ($amount) => number_format((float) $amount, 2, '.', ''))->all());
        $this->assertSame(0, $service->postThrough(CarbonImmutable::parse('2025-03-01'), $actor)['posted']);
        $this->assertDatabaseHas('activity_log', ['subject_type' => DepreciationEntry::class, 'event' => 'created', 'causer_id' => $actor->id]);
        $this->expectException(LogicException::class);
        $record->update(['acquisition_cost' => '1300.00']);
    }

    public function test_useful_life_skipped_assets_and_current_month_rejection(): void
    {
        $actor = $this->actor();
        $service = app(DepreciationService::class);
        $record = $this->asset();
        $service->activate($record, '2025-01-15', $actor);
        $other = $this->asset();
        $service->activate($other, '2025-01-15', $actor);
        $other->update(['status' => 'disposed']);
        $lost = $this->asset();
        $service->activate($lost, '2025-01-15', $actor);
        $lost->update(['status' => 'lost']);
        $result = $service->postThrough(CarbonImmutable::parse('2026-02-01'), $actor);
        $this->assertSame(12, $result['posted']);
        $this->assertSame(12, $record->depreciationEntries()->count());
        $this->assertSame(0, $other->depreciationEntries()->count());
        $this->assertSame(0, $lost->depreciationEntries()->count());
        $this->expectException(ValidationException::class);
        $service->postThrough(CarbonImmutable::parse('2026-03-01'), $actor);
    }

    public function test_reversal_blocks_catch_up_until_explicit_repost_and_updates_cards(): void
    {
        $actor = $this->actor();
        $record = $this->asset();
        $service = app(DepreciationService::class);
        $service->activate($record, '2025-01-15', $actor);
        $service->postThrough(CarbonImmutable::parse('2025-01-01'), $actor);
        $entry = $record->depreciationEntries()->sole();
        $service->reverse($entry, '2025-02-01', 'Correction', $actor);
        $this->assertDatabaseHas('activity_log', ['subject_type' => DepreciationReversal::class, 'event' => 'created', 'causer_id' => $actor->id]);
        $this->actingAs($actor)->get(route('ppe.show', $record))->assertOk()->assertSee('Accumulated depreciation: 0.00')->assertSee('Carrying amount: 1200.00');
        $blocked = $service->postThrough(CarbonImmutable::parse('2025-02-01'), $actor);
        $this->assertCount(1, $blocked['blocked']);
        $this->assertSame(0, $blocked['posted']);
        $repost = $service->postThrough(CarbonImmutable::parse('2025-02-01'), $actor, true);
        $this->assertSame(2, $repost['posted']);
        $this->assertSame(2, $record->depreciationEntries()->whereDate('period', '2025-01-01')->count());
        $this->get(route('ppe.show', $record))->assertOk()->assertSee('Accumulated depreciation: 190.00')->assertSee('Carrying amount: 1010.00');
        $this->get(route('ppe.depreciation.schedule', ['period' => '2025-01']))->assertOk()->assertSee($record->property_number)->assertSee('95.00');
        $this->get(route('ppe.depreciation.schedule', ['period' => '2025-03']))->assertOk()->assertSee('Formula amount')->assertSee('95.00');
    }

    public function test_zero_cent_months_do_not_create_false_gaps(): void
    {
        $actor = $this->actor();
        $record = $this->asset('available', '0.06');
        $service = app(DepreciationService::class);
        $service->activate($record, '2025-01-15', $actor);
        $service->postThrough(CarbonImmutable::parse('2025-12-01'), $actor);
        $this->assertSame(0, $service->postThrough(CarbonImmutable::parse('2025-12-01'), $actor)['posted']);
        $this->assertSame('0.06', number_format((float) $record->depreciationEntries()->sum('amount'), 2, '.', ''));
    }

    public function test_access_and_scheduler_configuration(): void
    {
        $auditor = $this->actor('Auditor');
        $record = $this->asset();
        $this->actingAs($auditor)->get(route('ppe.depreciation.schedule'))->assertOk();
        $this->post(route('ppe.depreciation.activate', $record), ['available_for_use_date' => '2025-01-15'])->assertForbidden();
        $this->artisan('ppe:depreciate', ['period' => '2025-01'])->assertExitCode(1)->execute();
        $actor = $this->actor();
        Setting::create(['key' => 'depreciation_actor_user_id', 'value' => (string) $actor->id]);
        $this->actingAs($actor)->post(route('ppe.depreciation.activate', $record), ['available_for_use_date' => '2025-01-15'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($record->fresh()->available_for_use_date);
        $this->artisan('ppe:depreciate', ['period' => '2025-01'])->expectsOutput('Posted 1 depreciation entries.')->assertExitCode(0)->execute();
        $this->artisan('ppe:depreciate', ['period' => '2025-01'])->assertExitCode(0)->execute();
        $this->assertSame(1, $record->depreciationEntries()->count());
        $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command ?? '', 'ppe:depreciate'));
        $this->assertCount(1, $events);
        $this->assertSame('0 1 1 * *', $events->first()->expression);
        $this->assertSame('Asia/Manila', $events->first()->timezone);
    }

    public function test_entries_and_reversals_are_append_only(): void
    {
        $actor = $this->actor();
        $record = $this->asset();
        $service = app(DepreciationService::class);
        $service->activate($record, '2025-01-15', $actor);
        $service->postThrough(CarbonImmutable::parse('2025-01-01'), $actor);
        $entry = $record->depreciationEntries()->sole();
        $service->reverse($entry, '2025-02-01', 'Correction', $actor);
        foreach ([$entry, $entry->reversal] as $model) {
            foreach (['save', 'delete'] as $operation) {
                try {
                    if ($operation === 'save') {
                        $model->amount = '1.00';
                    }
                    $model->$operation();
                    $this->fail("$operation should be rejected");
                } catch (LogicException $exception) {
                    $this->assertNotEmpty($exception->getMessage());
                }

            }
        }
    }

    public function test_later_period_must_be_reversed_first_and_command_reports_blocked_periods(): void
    {
        $actor = $this->actor();
        $record = $this->asset();
        $service = app(DepreciationService::class);
        $service->activate($record, '2025-01-15', $actor);
        $service->postThrough(CarbonImmutable::parse('2025-02-01'), $actor);
        $first = $record->depreciationEntries()->orderBy('period')->firstOrFail();
        try {
            $service->reverse($first, '2025-03-01', 'Correction', $actor);
            $this->fail('Earlier periods cannot be reversed first.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }
        $last = $record->depreciationEntries()->orderByDesc('period')->firstOrFail();
        $this->actingAs($this->actor('Auditor'))->post(route('ppe.depreciation.reverse', $last), [
            'document_date' => '2025-03-01', 'reason' => 'Correction',
        ])->assertForbidden();
        $service->reverse($last, '2025-03-01', 'Correction', $actor);
        Setting::create(['key' => 'depreciation_actor_user_id', 'value' => (string) $actor->id]);
        $this->artisan('ppe:depreciate', ['period' => '2025-02'])->assertExitCode(1)->execute();
        $this->artisan('ppe:depreciate', ['period' => '2025-02', '--repost-reversed' => true])->assertExitCode(0)->execute();
        $this->assertSame(2, $record->depreciationEntries()->whereDate('period', '2025-02-01')->count());
    }

    public function test_category_validation_and_role_permissions(): void
    {
        $admin = $this->actor('Admin');
        $this->actingAs($admin)->post(route('master-data.store', ['type' => 'categories']), [
            'name' => 'Invalid life', 'type' => 'property', 'useful_life_months' => 0,
        ])->assertSessionHasErrors('useful_life_months');
        $record = $this->asset();
        $stale = PropertyRecord::findOrFail($record->id);
        foreach (['Auditor', 'Approving Authority', 'Requesting Officer'] as $role) {
            $this->actingAs($this->actor($role))->post(route('ppe.depreciation.activate', $record), [
                'available_for_use_date' => '2025-01-15',
            ])->assertForbidden();
        }
        config(['spms.accounting_enabled' => true]);
        $accountant = $this->actor('Accounting Staff');
        $accountingRecord = $this->asset();
        $this->actingAs($accountant)->post(route('ppe.depreciation.activate', $accountingRecord), [
            'available_for_use_date' => '2025-01-15',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('ppe.depreciation.activate', $record), [
            'available_for_use_date' => '2024-12-31',
        ])->assertSessionHasErrors('available_for_use_date');
        $this->post(route('ppe.depreciation.activate', $record), ['available_for_use_date' => '2025-01-15'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $stale->acquisition_cost = '1300.00';
        try {
            $stale->save();
            $this->fail('Activated estimates cannot be changed.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('cannot be changed', $exception->getMessage());
        }

    }

    public function test_reversal_requires_a_different_eligible_user_when_available(): void
    {
        $poster = $this->actor();
        $record = $this->asset();
        $service = app(DepreciationService::class);
        $service->activate($record, '2025-01-15', $poster);
        $service->postThrough(CarbonImmutable::parse('2025-01-01'), $poster);
        $entry = $record->depreciationEntries()->sole();
        config(['spms.accounting_enabled' => true]);
        $reviewer = $this->actor('Accounting Staff');
        try {
            $service->reverse($entry, '2025-02-01', 'Correction', $poster);
            $this->fail('The posting and activating user cannot reverse while another eligible user exists.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }
        $service->reverse($entry, '2025-02-01', 'Correction', $reviewer);
        $this->assertNotNull($entry->fresh()->reversal);
    }

    public function test_supply_roles_can_manage_depreciation_but_other_roles_cannot(): void
    {
        foreach (['Admin', 'Supply Officer', 'Property Custodian', 'Requesting Officer', 'Approving Authority', 'Auditor', 'Accounting Staff'] as $role) {
            $user = $this->actor($role);
            foreach ([false, true] as $enabled) {
                config(['spms.accounting_enabled' => $enabled]);
                $this->assertSame(in_array($role, ['Admin', 'Supply Officer', 'Property Custodian'], true)
                    || ($role === 'Accounting Staff' && $enabled),
                    \Gate::forUser($user)->allows('manageDepreciation', PropertyRecord::class), $role);
            }
        }
    }

    public function test_legacy_activation_with_unknown_user_requires_reconciliation(): void
    {
        $poster = $this->actor();
        $record = $this->asset();
        $service = app(DepreciationService::class);
        $service->activate($record, '2025-01-15', $poster);
        $service->postThrough(CarbonImmutable::parse('2025-01-01'), $poster);
        \DB::table('property_records')->where('id', $record->id)->update(['depreciation_activated_by_user_id' => null]);
        $reviewer = $this->actor('Property Custodian');
        try {
            $service->reverse($record->depreciationEntries()->sole(), '2025-02-01', 'Correction', $reviewer);
            $this->fail('Unknown activation provenance requires reconciliation.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('unknown', $exception->errors()['entry'][0]);
        }
    }

    public function test_activator_backfill_only_uses_unambiguous_matching_audit_history(): void
    {
        $original = \DB::getDefaultConnection();
        config(['database.connections.migration_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
        \DB::setDefaultConnection('migration_test');
        try {
            \Schema::create('users', fn ($table) => $table->id());
            \Schema::create('property_records', function ($table): void {
                $table->id();
                $table->date('available_for_use_date')->nullable();
            });
            \Schema::create('activity_log', function ($table): void {
                $table->id();
                $table->string('subject_type');
                $table->unsignedBigInteger('subject_id');
                $table->string('event');
                $table->nullableMorphs('causer');
                $table->text('properties');
            });
            \DB::table('users')->insert([['id' => 1], ['id' => 2]]);
            foreach ([1, 2, 3] as $id) {
                \DB::table('property_records')->insert(['id' => $id, 'available_for_use_date' => '2025-01-15']);
            }
            foreach ([[1, 1], [2, 1], [2, 2]] as [$recordId, $userId]) {
                \DB::table('activity_log')->insert([
                    'subject_type' => PropertyRecord::class, 'subject_id' => $recordId, 'event' => 'updated',
                    'causer_type' => User::class, 'causer_id' => $userId,
                    'properties' => json_encode(['old' => ['available_for_use_date' => null],
                        'attributes' => ['available_for_use_date' => '2025-01-15']], JSON_THROW_ON_ERROR),
                ]);
            }
            $migration = require database_path('migrations/2026_12_02_070000_record_depreciation_activator.php');
            $migration->up();
            $this->assertSame(1, \DB::table('property_records')->where('id', 1)->value('depreciation_activated_by_user_id'));
            $this->assertNull(\DB::table('property_records')->where('id', 2)->value('depreciation_activated_by_user_id'));
            $this->assertNull(\DB::table('property_records')->where('id', 3)->value('depreciation_activated_by_user_id'));
        } finally {
            \DB::setDefaultConnection($original);
            \DB::purge('migration_test');
        }
    }

    public function test_inconsistent_legacy_history_is_rejected_without_new_postings(): void
    {
        $actor = $this->actor();
        $record = $this->asset();
        $service = app(DepreciationService::class);
        $service->activate($record, '2025-01-15', $actor);
        $document = Document::factory()->create(['type' => 'DEP', 'fund_id' => $record->fund_id]);
        DepreciationEntry::factory()->create([
            'property_record_id' => $record->id, 'document_id' => $document->id,
            'period' => '2025-01-01', 'amount' => '2000.00',
        ]);
        $document->update(['status' => 'posted', 'posted_at' => now()]);
        try {
            $service->postThrough(CarbonImmutable::parse('2025-02-01'), $actor);
            $this->fail('Invalid legacy history must be reviewed.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('inconsistent depreciation history', $exception->getMessage());
        }
        $this->assertSame(1, $record->depreciationEntries()->count());
    }
}
