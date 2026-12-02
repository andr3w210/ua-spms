<?php

namespace App\Services;

use App\Models\Disposal;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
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

class DisposalService
{
    public function __construct(private DocumentNumberService $numbers, private PropertyExitService $propertyExit) {}

    public function create(array $data, User $user): Disposal
    {
        Gate::forUser($user)->authorize('create', Disposal::class);
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'mode' => ['required', Rule::in(['sale', 'transfer_without_cost', 'destruction', 'others'])],
            'mode_details' => ['required', 'string', 'max:2000'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:250'],
            'items.*.property_record_id' => ['required', 'integer', 'distinct', Rule::exists('property_records', 'id')->whereNull('deleted_at')],
            'items.*.condition' => ['required', 'string', 'max:255'],
            'items.*.appraised_value' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'items.*.remarks' => ['nullable', 'string', 'max:2000'],
            'committee' => ['required', 'array', 'min:2', 'max:20'],
            'committee.*' => ['required', 'integer', 'distinct', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'findings' => ['required', 'string', 'max:5000'],
        ])->validate();
        $employee = $this->employee($user);

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($data, $user, $employee): Disposal {
            $ids = array_column($data['items'], 'property_record_id');
            sort($ids, SORT_NUMERIC);
            $records = PropertyRecord::whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($records->count() !== count($ids)) {
                throw ValidationException::withMessages(['items' => 'A selected property record is unavailable.']);
            }
            $first = $records->first();
            $fund = Fund::whereKey($first->fund_id)->lockForUpdate()->firstOrFail();
            $officeId = null;
            $assignments = [];
            foreach ($records as $record) {
                $assignment = $record->assignments()->orderByDesc('id')->lockForUpdate()->first();
                if (! $assignment || $assignment->custody_state !== 'active'
                    || ! in_array($record->classification, ['ppe', 'semi_expendable_low', 'semi_expendable_high'], true)
                    || ! in_array($record->status, ['available', 'issued', 'damaged'], true)
                    || (int) $record->fund_id !== (int) $fund->id
                    || ($officeId !== null && (int) $assignment->office_id !== $officeId)) {
                    throw ValidationException::withMessages(['items' => 'Items must have active custody in one office and fund and cannot be missing, lost or disposed.']);
                }
                $this->propertyExit->validateCurrent($record, $assignment->id, $record->status, $data['document_date']);
                $officeId = (int) $assignment->office_id;
                $assignments[$record->id] = $assignment;
            }
            $entity = Setting::where('key', 'entity_name')->value('value');
            $rc = $assignments[$first->id]->document->responsibility_center_code;
            if (! is_string($entity) || $entity === '' || ! $rc) {
                throw new RuntimeException('Entity name and the current custody responsibility center are required.');
            }
            $date = CarbonImmutable::parse($data['document_date']);
            $document = Document::create([
                'type' => 'IIRUP', 'document_number' => $this->numbers->next('IIRUP', $date), 'document_date' => $date,
                'fund_id' => $fund->id, 'office_id' => $officeId, 'entity_name' => $entity,
                'fund_cluster' => $fund->fund_cluster, 'responsibility_center_code' => $rc,
                'status' => 'draft', 'created_by' => $user->id,
            ]);
            $document->signatories()->create(['employee_id' => $employee->id, 'role' => 'prepared_by', 'name' => $employee->name, 'position' => $employee->position]);
            $disposal = Disposal::create([
                'document_id' => $document->id, 'approval_status' => 'draft', 'mode' => $data['mode'],
                'mode_details' => $data['mode_details'], 'remarks' => $data['remarks'] ?? null,
            ]);
            foreach ($data['items'] as $line) {
                $record = $records[$line['property_record_id']];
                $disposal->items()->create([
                    'property_record_id' => $record->id, 'condition' => $line['condition'],
                    'appraised_value' => $line['appraised_value'], 'remarks' => $line['remarks'] ?? null,
                    'property_assignment_id' => $assignments[$record->id]->id, 'status_before' => $record->status,
                ]);
            }
            foreach ($data['committee'] as $id) {
                $disposal->inspections()->create(['employee_id' => $id, 'findings' => $data['findings']]);
            }

            return $disposal;
        }, 3));
    }

    public function submit(Disposal $disposal, User $user): void
    {
        Gate::forUser($user)->authorize('create', Disposal::class);
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($disposal): void {
            $document = Document::whereKey($disposal->document_id)->lockForUpdate()->firstOrFail();
            $disposal = Disposal::whereKey($disposal->id)->lockForUpdate()->firstOrFail();
            if ($document->type !== 'IIRUP' || $document->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Only a draft IIRUP may be submitted.']);
            }
            $disposal->update(['approval_status' => 'submitted']);
            $document->update(['status' => 'submitted']);
        }, 3));
    }

    public function review(Disposal $disposal, User $user): void
    {
        Gate::forUser($user)->authorize('review', Disposal::class);
        $employee = $this->employee($user);
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($disposal, $user, $employee): void {
            $document = Document::whereKey($disposal->document_id)->lockForUpdate()->firstOrFail();
            $disposal = Disposal::whereKey($disposal->id)->lockForUpdate()->firstOrFail();
            if ($document->type !== 'IIRUP' || $document->status !== 'submitted' || (int) $document->created_by === (int) $user->id) {
                throw ValidationException::withMessages(['status' => 'Review requires a submitted IIRUP and a reviewer different from the preparer.']);
            }
            $document->signatories()->create(['employee_id' => $employee->id, 'role' => 'reviewed_by', 'name' => $employee->name, 'position' => $employee->position]);
            $disposal->update(['approval_status' => 'reviewed', 'reviewed_by_user_id' => $user->id]);
            $document->update(['status' => 'reviewed']);
        }, 3));
    }

    public function approve(Disposal $disposal, string $date, User $user): void
    {
        Gate::forUser($user)->authorize('approve', Disposal::class);
        Validator::make(['approved_on' => $date], ['approved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']])->validate();
        $employee = $this->employee($user);
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($disposal, $date, $user, $employee): void {
            $document = Document::whereKey($disposal->document_id)->lockForUpdate()->firstOrFail();
            $disposal = Disposal::whereKey($disposal->id)->lockForUpdate()->firstOrFail();
            if ($document->type !== 'IIRUP' || $document->status !== 'reviewed'
                || in_array((int) $user->id, [(int) $document->created_by, (int) $disposal->reviewed_by_user_id], true)
                || $date < $document->document_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['status' => 'Approval requires a reviewed IIRUP, a third user and a valid approval date.']);
            }
            $lines = $disposal->items()->orderBy('property_record_id')->lockForUpdate()->get();
            if ($lines->isEmpty() || $disposal->inspections()->count() < 2) {
                throw ValidationException::withMessages(['items' => 'A committee inspection and property items are required.']);
            }
            $records = PropertyRecord::whereKey($lines->pluck('property_record_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($records->count() !== $lines->count()) {
                throw ValidationException::withMessages(['items' => 'A property record is unavailable.']);
            }
            foreach ($lines as $line) {
                $record = $records[$line->property_record_id];
                $assignment = $this->propertyExit->validateCurrent($record, $line->property_assignment_id, $line->status_before, $date);
                $line->update(['carrying_amount' => $this->propertyExit->carryingAmount($record, $date)]);
                $document->propertyDocumentItems()->create(['property_record_id' => $record->id]);
                $record->assignments()->create(['employee_id' => $assignment->employee_id, 'office_id' => $assignment->office_id,
                    'document_id' => $document->id, 'assigned_at' => $date, 'custody_state' => 'ended']);
                $record->update(['status' => 'disposed']);
            }
            $document->signatories()->create(['employee_id' => $employee->id, 'role' => 'approved_by', 'name' => $employee->name, 'position' => $employee->position]);
            $disposal->update(['approval_status' => 'approved', 'approved_on' => $date]);
            $document->update(['status' => 'posted', 'posted_at' => now()]);
        }, 3));
    }

    public function reverse(Disposal $disposal, array $data, User $user): Document
    {
        Gate::forUser($user)->authorize('reverse', Disposal::class);
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:2000'],
        ])->validate();
        $employee = $this->employee($user);

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($disposal, $data, $user, $employee): Document {
            $source = Document::whereKey($disposal->document_id)->lockForUpdate()->firstOrFail();
            $disposal = Disposal::whereKey($disposal->id)->lockForUpdate()->firstOrFail();
            if ($source->type !== 'IIRUP' || $source->status !== 'posted' || $source->reversals()->exists()
                || $data['document_date'] < $disposal->approved_on) {
                throw ValidationException::withMessages(['document' => 'Only an unreversed disposal can be reversed on or after approval.']);
            }
            $lines = $disposal->items()->orderBy('property_record_id')->lockForUpdate()->get();
            $records = PropertyRecord::whereKey($lines->pluck('property_record_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($lines->isEmpty() || $lines->count() !== $records->count()) {
                throw ValidationException::withMessages(['document' => 'Property history is incomplete.']);
            }
            foreach ($lines as $line) {
                $record = $records[$line->property_record_id];
                $current = $record->assignments()->orderByDesc('id')->lockForUpdate()->first();
                $originalLine = $source->propertyDocumentItems()->where('property_record_id', $record->id)->firstOrFail();
                if ($record->status !== 'disposed' || ! $current || $current->custody_state !== 'ended'
                    || (int) $current->document_id !== (int) $source->id
                    || PropertyDocumentItem::where('property_record_id', $record->id)->where('id', '>', $originalLine->id)->exists()
                    || $record->propertyCountItems()->whereHas('physicalCount', fn ($query) => $query->where('count_date', '>=', $disposal->approved_on))->exists()) {
                    throw ValidationException::withMessages(['document' => 'Later property activity prevents reversal.']);
                }
            }
            $date = CarbonImmutable::parse($data['document_date']);
            $reversal = Document::create([
                'type' => 'REV', 'document_number' => $this->numbers->next('REV', $date), 'document_date' => $date,
                'fund_id' => $source->fund_id, 'office_id' => $source->office_id, 'entity_name' => $source->entity_name,
                'fund_cluster' => $source->fund_cluster, 'responsibility_center_code' => $source->responsibility_center_code,
                'reverses_document_id' => $source->id, 'reversal_reason' => $data['reason'], 'status' => 'draft', 'created_by' => $user->id,
            ]);
            $reversal->signatories()->create(['employee_id' => $employee->id, 'role' => 'authorized_by', 'name' => $employee->name, 'position' => $employee->position]);
            foreach ($lines as $line) {
                $record = $records[$line->property_record_id];
                $prior = $record->assignments()->whereKey($line->property_assignment_id)->firstOrFail();
                $record->assignments()->create(['employee_id' => $prior->employee_id, 'office_id' => $prior->office_id,
                    'document_id' => $reversal->id, 'assigned_at' => $date, 'custody_state' => 'active']);
                $reversal->propertyDocumentItems()->create(['property_record_id' => $record->id]);
                $record->update(['status' => $line->status_before]);
            }
            $reversal->update(['status' => 'posted', 'posted_at' => now()]);

            return $reversal;
        }, 3));
    }

    private function employee(User $user): Employee
    {
        return $user->employee ?? throw ValidationException::withMessages(['signatory' => 'The user must be linked to an active employee.']);
    }
}
