<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Fund;
use App\Models\PhysicalCount;
use App\Models\PropertyAssignment;
use App\Models\PropertyRecord;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SemiExpendableScreensTest extends TestCase
{
    use RefreshDatabase;

    public function test_officer_can_post_ics_and_view_custody_card(): void
    {
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Property Custodian');
        $initial = Employee::factory()->create();
        $recipient = Employee::factory()->create();
        $fund = Fund::factory()->create();
        $record = PropertyRecord::factory()->create(['fund_id' => $fund->id, 'classification' => 'semi_expendable_low', 'status' => 'available']);
        PropertyAssignment::factory()->create(['property_record_id' => $record->id, 'employee_id' => $initial->id, 'office_id' => $initial->office_id, 'assigned_at' => '2026-01-01']);
        $this->actingAs($user)->get(route('semi-expendable.index'))->assertOk()->assertSee($record->property_number);
        $this->get(route('semi-expendable.documents.create', ['type' => 'ICS']))->assertOk();
        $this->post(route('semi-expendable.documents.store'), [
            'type' => 'ICS', 'document_date' => '2026-01-02', 'fund_id' => $fund->id,
            'office_id' => $recipient->office_id, 'responsibility_center_code' => 'RC-01',
            'issued_by' => $initial->id, 'received_by' => $recipient->id, 'records' => [$record->id],
        ])->assertSessionHasNoErrors();
        $this->get(route('semi-expendable.show', $record))->assertOk()->assertSee($recipient->name);
        $this->get(route('semi-expendable.registry'))->assertOk()->assertSee($record->property_number)->assertSee($recipient->name);
        $this->get(route('semi-expendable.counts.create'))->assertOk();
        $this->get(route('semi-expendable.counts.create', ['fund_id' => $fund->id, 'office_id' => $recipient->office_id]))
            ->assertOk()->assertSee($record->property_number);
        $assignment = $record->assignments()->latest('id')->firstOrFail();
        $response = $this->post(route('semi-expendable.counts.store'), [
            'count_date' => '2026-01-03', 'fund_id' => $fund->id, 'office_id' => $recipient->office_id,
            'responsibility_center_code' => 'RC-01', 'counted_by' => $recipient->id,
            'items' => [['property_record_id' => $record->id, 'assignment_id' => $assignment->id, 'found' => '0', 'remarks' => 'Investigate']],
        ]);
        $response->assertSessionHasNoErrors()->assertRedirect();
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Missing')->assertSee('Investigate');
        $this->get(route('semi-expendable.counts.index'))->assertOk();
        $this->post(route('semi-expendable.documents.reverse', $assignment->document_id), [
            'document_date' => '2026-01-04', 'reason' => 'Incorrect issuance', 'signatory_id' => $recipient->id,
        ])->assertSessionHasErrors('document');
        $count = PhysicalCount::latest('id')->firstOrFail();
        $this->get(route('physical-counts.show', $count))->assertNotFound();
        $this->get(route('physical-counts.index'))->assertDontSee($count->document->document_number);
        $this->post(route('semi-expendable.counts.reverse', $count), [
            'document_date' => '2026-01-04', 'reason' => 'Incorrect count', 'signatory_id' => $recipient->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('semi-expendable.counts.show', $count))->assertOk()->assertSee('Incorrect count')->assertSee('Reversed by');
        $this->get(route('semi-expendable.counts.index'))->assertSee('(reversed)');
        $this->assertSame('issued', $record->fresh()->status);
    }

    public function test_auditor_cannot_post_property_custody_documents(): void
    {
        config(['spms.admin_email' => null, 'spms.admin_password' => null]);
        $this->seed(DatabaseSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Auditor');
        $this->actingAs($user)->get(route('semi-expendable.index'))->assertOk();
        $this->get(route('semi-expendable.documents.create', ['type' => 'ICS']))->assertForbidden();
        $this->post(route('semi-expendable.documents.store'), [])->assertForbidden();
        $this->get(route('semi-expendable.registry'))->assertOk();
        $this->get(route('semi-expendable.counts.index'))->assertOk();
        $this->get(route('semi-expendable.counts.create'))->assertForbidden();
        $this->post(route('semi-expendable.counts.store'), [])->assertForbidden();
    }
}
