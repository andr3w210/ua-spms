<?php

namespace App\Services;

use App\Models\AccountabilityRelief;
use App\Models\Disposal;
use App\Models\Document;
use App\Models\Fund;
use App\Models\LossReport;
use App\Models\PropertyDocumentItem;
use App\Models\PropertyRecord;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Activitylog\Support\CauserResolver;

class LossReportService
{
    public function __construct(private DocumentNumberService $numbers, private PropertyExitService $propertyExit) {}

    public function create(array $data, User $user): LossReport
    {
        Gate::forUser($user)->authorize('create', Disposal::class);
        $data = Validator::make($data, [
            'property_record_id' => ['required', 'integer', Rule::exists('property_records', 'id')->whereNull('deleted_at')],
            'document_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'incident_type' => ['required', Rule::in(['lost', 'stolen', 'damaged', 'destroyed'])],
            'circumstances' => ['required', 'string', 'max:5000'],
            'evidence_reference' => ['required', 'string', 'max:255'],
        ])->validate();
        $employee = $this->employee($user);

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($data, $user, $employee): LossReport {
            $record = PropertyRecord::whereKey($data['property_record_id'])->lockForUpdate()->firstOrFail();
            $assignment = $record->assignments()->orderByDesc('id')->lockForUpdate()->first();
            if (! $assignment || $assignment->custody_state !== 'active'
                || ! in_array($record->classification, ['ppe', 'semi_expendable_low', 'semi_expendable_high'], true)
                || ! in_array($record->status, ['available', 'issued', 'missing', 'damaged'], true)) {
                throw ValidationException::withMessages(['property_record_id' => 'Select property with active custody that has not been lost or disposed.']);
            }
            $this->propertyExit->validateCurrent($record, $assignment->id, $record->status, $data['document_date']);
            $fund = Fund::whereKey($record->fund_id)->lockForUpdate()->firstOrFail();
            $entity = Setting::where('key', 'entity_name')->value('value');
            $rc = $assignment->document->responsibility_center_code;
            if (! is_string($entity) || $entity === '' || ! $rc) {
                throw new RuntimeException('Entity name and the current custody responsibility center are required.');
            }
            $date = CarbonImmutable::parse($data['document_date']);
            $document = Document::create([
                'type' => 'RLSDDP', 'document_number' => $this->numbers->next('RLSDDP', $date),
                'document_date' => $date, 'fund_id' => $fund->id, 'office_id' => $assignment->office_id,
                'entity_name' => $entity, 'fund_cluster' => $fund->fund_cluster, 'responsibility_center_code' => $rc,
                'status' => 'draft', 'created_by' => $user->id,
            ]);
            $document->signatories()->create(['employee_id' => $employee->id, 'role' => 'prepared_by', 'name' => $employee->name, 'position' => $employee->position]);

            return LossReport::create([
                'document_id' => $document->id, 'property_record_id' => $record->id,
                'property_assignment_id' => $assignment->id, 'incident_type' => $data['incident_type'],
                'circumstances' => $data['circumstances'], 'evidence_reference' => $data['evidence_reference'],
                'status_before' => $record->status,
            ]);
        }, 3));
    }

    public function submit(LossReport $report, User $user): void
    {
        Gate::forUser($user)->authorize('create', Disposal::class);
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($report): void {
            $document = Document::whereKey($report->document_id)->lockForUpdate()->firstOrFail();
            if ($document->status !== 'draft' || $document->type !== 'RLSDDP') {
                throw ValidationException::withMessages(['status' => 'Only a draft loss report can be submitted.']);
            }
            $document->update(['status' => 'submitted']);
        }, 3));
    }

    public function approve(LossReport $report, string $date, User $user): void
    {
        Gate::forUser($user)->authorize('approve', Disposal::class);
        Validator::make(['approved_on' => $date], ['approved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']])->validate();
        $employee = $this->employee($user);
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($report, $date, $user, $employee): void {
            $document = Document::whereKey($report->document_id)->lockForUpdate()->firstOrFail();
            $report = LossReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            if ($document->type !== 'RLSDDP' || $document->status !== 'submitted'
                || (int) $document->created_by === (int) $user->id || $date < $document->document_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['status' => 'Approval requires a submitted report, a different approver and a valid approval date.']);
            }
            $record = PropertyRecord::whereKey($report->property_record_id)->lockForUpdate()->firstOrFail();
            $assignment = $this->propertyExit->validateCurrent($record, $report->property_assignment_id, $report->status_before, $date);
            if (in_array($report->incident_type, ['lost', 'stolen', 'destroyed'], true)) {
                $this->propertyExit->carryingAmount($record, $date);
                $record->assignments()->create([
                    'employee_id' => $assignment->employee_id, 'office_id' => $assignment->office_id,
                    'document_id' => $document->id, 'assigned_at' => $date, 'custody_state' => 'ended',
                ]);
                $record->update(['status' => 'lost']);
            } else {
                $record->update(['status' => 'damaged']);
            }
            $report->update(['approved_on' => $date]);
            $document->propertyDocumentItems()->create(['property_record_id' => $record->id]);
            $document->signatories()->create(['employee_id' => $employee->id, 'role' => 'approved_by', 'name' => $employee->name, 'position' => $employee->position]);
            $document->update(['status' => 'posted', 'posted_at' => now()]);
        }, 3));
    }

    public function recordRelief(LossReport $report, array $data, User $user): Document
    {
        Gate::forUser($user)->authorize('recordRelief', Disposal::class);
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'authority_reference' => ['required', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ])->validate();
        $employee = $this->employee($user);

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($report, $data, $user, $employee): Document {
            $report = LossReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            $source = Document::whereKey($report->document_id)->lockForUpdate()->firstOrFail();
            if ($source->status !== 'posted' || ! in_array($report->incident_type, ['lost', 'stolen', 'destroyed'], true)
                || $report->activeRelief()->exists() || $source->reversals()->exists()
                || $data['document_date'] < $report->approved_on) {
                throw ValidationException::withMessages(['authority_reference' => 'Record relief only once for an approved, unreversed loss and on or after approval.']);
            }
            $date = CarbonImmutable::parse($data['document_date']);
            $document = Document::create([
                'type' => 'REL', 'document_number' => $this->numbers->next('REL', $date), 'document_date' => $date,
                'fund_id' => $source->fund_id, 'office_id' => $source->office_id,
                'entity_name' => $source->entity_name, 'fund_cluster' => $source->fund_cluster,
                'responsibility_center_code' => $source->responsibility_center_code, 'status' => 'draft', 'created_by' => $user->id,
            ]);
            AccountabilityRelief::create(['document_id' => $document->id, 'loss_report_id' => $report->id,
                'authority_reference' => $data['authority_reference'], 'remarks' => $data['remarks'] ?? null]);
            $document->signatories()->create(['employee_id' => $employee->id, 'role' => 'recorded_by', 'name' => $employee->name, 'position' => $employee->position]);
            $document->update(['status' => 'posted', 'posted_at' => now()]);

            return $document;
        }, 3));
    }

    public function reverse(LossReport $report, array $data, User $user): Document
    {
        Gate::forUser($user)->authorize('reverse', Disposal::class);
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:2000'],
        ])->validate();
        $employee = $this->employee($user);

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($report, $data, $user, $employee): Document {
            $source = Document::whereKey($report->document_id)->lockForUpdate()->firstOrFail();
            $report = LossReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            if ($source->status !== 'posted' || $source->type !== 'RLSDDP' || $source->reversals()->exists()
                || $report->activeRelief()->exists() || $data['document_date'] < $report->approved_on) {
                throw ValidationException::withMessages(['document' => 'Only an unreversed report without recorded legal relief can be reversed on or after approval.']);
            }
            $record = PropertyRecord::whereKey($report->property_record_id)->lockForUpdate()->firstOrFail();
            $current = $record->assignments()->orderByDesc('id')->lockForUpdate()->first();
            $loss = in_array($report->incident_type, ['lost', 'stolen', 'destroyed'], true);
            $line = $source->propertyDocumentItems()->where('property_record_id', $record->id)->firstOrFail();
            if (! $current || $record->status !== ($loss ? 'lost' : 'damaged')
                || ($loss && ((int) $current->document_id !== (int) $source->id || $current->custody_state !== 'ended'))
                || (! $loss && (int) $current->id !== (int) $report->property_assignment_id)
                || PropertyDocumentItem::where('property_record_id', $record->id)->where('id', '>', $line->id)->exists()
                || $record->propertyCountItems()->whereHas('physicalCount', fn ($query) => $query->where('count_date', '>=', $report->approved_on))->exists()) {
                throw ValidationException::withMessages(['document' => 'Later property activity prevents reversing this report.']);
            }
            $date = CarbonImmutable::parse($data['document_date']);
            $reversal = Document::create([
                'type' => 'REV', 'document_number' => $this->numbers->next('REV', $date), 'document_date' => $date,
                'fund_id' => $source->fund_id, 'office_id' => $source->office_id, 'entity_name' => $source->entity_name,
                'fund_cluster' => $source->fund_cluster, 'responsibility_center_code' => $source->responsibility_center_code,
                'reverses_document_id' => $source->id, 'reversal_reason' => $data['reason'], 'status' => 'draft', 'created_by' => $user->id,
            ]);
            $reversal->signatories()->create(['employee_id' => $employee->id, 'role' => 'authorized_by', 'name' => $employee->name, 'position' => $employee->position]);
            $reversal->propertyDocumentItems()->create(['property_record_id' => $record->id]);
            if ($loss) {
                $prior = $report->assignment;
                $record->assignments()->create([
                    'employee_id' => $prior->employee_id, 'office_id' => $prior->office_id,
                    'document_id' => $reversal->id, 'assigned_at' => $date, 'custody_state' => 'active',
                ]);
            }
            $record->update(['status' => $report->status_before]);
            $reversal->update(['status' => 'posted', 'posted_at' => now()]);

            return $reversal;
        }, 3));
    }

    public function reverseRelief(LossReport $report, array $data, User $user): Document
    {
        Gate::forUser($user)->authorize('recordRelief', Disposal::class);
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:2000'],
        ])->validate();
        $employee = $this->employee($user);

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($report, $data, $user, $employee): Document {
            $report = LossReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            $relief = $report->activeRelief()->lockForUpdate()->first();
            if (! $relief) {
                throw ValidationException::withMessages(['document' => 'No active relief record is available for reversal.']);
            }
            $source = Document::whereKey($relief->document_id)->lockForUpdate()->firstOrFail();
            if ($source->reversals()->exists() || $data['document_date'] < $source->document_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['document' => 'The reversal cannot precede the relief record.']);
            }
            $date = CarbonImmutable::parse($data['document_date']);
            $reversal = Document::create([
                'type' => 'REV', 'document_number' => $this->numbers->next('REV', $date), 'document_date' => $date,
                'fund_id' => $source->fund_id, 'office_id' => $source->office_id, 'entity_name' => $source->entity_name,
                'fund_cluster' => $source->fund_cluster, 'responsibility_center_code' => $source->responsibility_center_code,
                'reverses_document_id' => $source->id, 'reversal_reason' => $data['reason'], 'status' => 'draft', 'created_by' => $user->id,
            ]);
            $reversal->signatories()->create(['employee_id' => $employee->id, 'role' => 'authorized_by', 'name' => $employee->name, 'position' => $employee->position]);
            $reversal->update(['status' => 'posted', 'posted_at' => now()]);

            return $reversal;
        }, 3));
    }

    private function employee(User $user): \App\Models\Employee
    {
        return $user->employee ?? throw ValidationException::withMessages(['signatory' => 'The user must be linked to an active employee.']);
    }
}
