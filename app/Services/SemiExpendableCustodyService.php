<?php

namespace App\Services;

use App\Enums\ItemClassification;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\PropertyRecord;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Activitylog\Support\CauserResolver;

class SemiExpendableCustodyService
{
    public function __construct(private DocumentNumberService $numbers) {}

    public function post(string $type, array $data, User $user): Document
    {
        if (! in_array($type, ['ICS', 'RRSP', 'PAR', 'RRPPE', 'PTR'], true)) {
            throw new \InvalidArgumentException('Unsupported custody document.');
        }
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'fund_id' => ['required', 'integer', Rule::exists('funds', 'id')->whereNull('deleted_at')],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'issued_by' => array_filter(['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at'), $type === 'PTR' ? null : 'different:received_by']),
            'received_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'records' => ['required', 'array', 'min:1', 'max:250'],
            'records.*' => ['required', 'integer', 'distinct', Rule::exists('property_records', 'id')->whereNull('deleted_at')],
        ])->validate();

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($type, $data, $user): Document {
            $fund = Fund::whereKey($data['fund_id'])->lockForUpdate()->firstOrFail();
            $ids = $data['records'];
            sort($ids, SORT_NUMERIC);
            $records = PropertyRecord::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($records->count() !== count($ids)) {
                throw ValidationException::withMessages(['records' => 'A selected property record is unavailable.']);
            }
            $issuer = Employee::findOrFail($data['issued_by']);
            $receiver = Employee::findOrFail($data['received_by']);
            $ppe = in_array($type, ['PAR', 'RRPPE', 'PTR'], true);
            if ($ppe && ($type !== 'PTR' || (int) $issuer->id !== (int) $receiver->id)
                && (int) $receiver->office_id !== (int) $data['office_id']) {
                throw ValidationException::withMessages(['office_id' => "The destination office must match the new custodian's office."]);
            }
            $expectedStatus = in_array($type, ['ICS', 'PAR'], true) ? 'available' : 'issued';
            foreach ($records as $record) {
                $current = $record->assignments()->orderByDesc('id')->lockForUpdate()->first();
                $classifications = $ppe ? [ItemClassification::Ppe->value] : [ItemClassification::SemiExpendableLow->value, ItemClassification::SemiExpendableHigh->value];
                if (! in_array($record->classification, $classifications, true)
                    || (int) $record->fund_id !== (int) $fund->id || $record->status !== $expectedStatus
                    || ! $current || (int) $current->employee_id !== (int) $issuer->id
                    || ($type === 'PTR' && (int) $current->employee_id === (int) $receiver->id && (int) $current->office_id === (int) $data['office_id'])
                    || $current->assigned_at->format('Y-m-d') > $data['document_date']
                    || $record->propertyCountItems()->whereHas('physicalCount', fn ($query) => $query->where('count_date', '>', $data['document_date']))->exists()) {
                    throw ValidationException::withMessages(['records' => 'Each selected item must be in the correct status, fund and issuer custody, and the date cannot precede its last custody change or physical count.']);
                }
            }
            $entityName = Setting::where('key', 'entity_name')->value('value');
            if (! is_string($entityName) || $entityName === '') {
                throw new RuntimeException('Entity name is not configured.');
            }
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['document_date']);
            $document = Document::create([
                'type' => $type, 'document_number' => $this->numbers->next($type, $date),
                'document_date' => $date, 'fund_id' => $fund->id, 'office_id' => $data['office_id'],
                'entity_name' => $entityName, 'fund_cluster' => $fund->fund_cluster,
                'responsibility_center_code' => $data['responsibility_center_code'],
                'status' => 'draft', 'created_by' => $user->id,
            ]);
            foreach (['issued_by' => $issuer, 'received_by' => $receiver] as $role => $employee) {
                $document->signatories()->create([
                    'employee_id' => $employee->id, 'role' => $role,
                    'name' => $employee->name, 'position' => $employee->position,
                ]);
            }
            foreach ($records as $record) {
                $document->propertyDocumentItems()->create(['property_record_id' => $record->id]);
                $record->assignments()->create([
                    'employee_id' => $receiver->id, 'office_id' => $type === 'PTR' ? $data['office_id'] : $receiver->office_id,
                    'document_id' => $document->id, 'assigned_at' => $date,
                ]);
                if ($type === 'PTR') {
                    $document->propertyTransfers()->create([
                        'property_record_id' => $record->id, 'from_employee_id' => $issuer->id, 'to_employee_id' => $receiver->id,
                    ]);
                }
                $record->update(['status' => in_array($type, ['ICS', 'PAR', 'PTR'], true) ? 'issued' : 'available']);
            }
            $document->update(['status' => 'posted', 'posted_at' => now()]);

            return $document;
        }));
    }

    public function reverse(Document $original, array $data, User $user): Document
    {
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:2000'],
            'signatory_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
        ])->validate();

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($original, $data, $user): Document {
            $document = Document::whereKey($original->id)->lockForUpdate()->firstOrFail();
            if (! in_array($document->type, ['ICS', 'RRSP', 'PAR', 'RRPPE', 'PTR'], true) || $document->status !== 'posted'
                || $document->reversals()->exists() || $data['document_date'] < $document->document_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['document' => 'Only an unreversed posted custody document can be reversed on or after its date.']);
            }
            Fund::whereKey($document->fund_id)->lockForUpdate()->firstOrFail();
            $ids = $document->propertyDocumentItems()->orderBy('property_record_id')->pluck('property_record_id');
            $records = PropertyRecord::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($ids->isEmpty() || $records->count() !== $ids->count()) {
                throw ValidationException::withMessages(['document' => 'Property records are missing or archived; review the document before reversal.']);
            }
            $priorAssignments = [];
            foreach ($records as $record) {
                $current = $record->assignments()->orderByDesc('id')->lockForUpdate()->first();
                $prior = $current ? $record->assignments()->where('id', '<', $current->id)->orderByDesc('id')->lockForUpdate()->first() : null;
                $expectedStatus = in_array($document->type, ['ICS', 'PAR', 'PTR'], true) ? 'issued' : 'available';
                if (! $current || $current->document_id !== $document->id || ! $prior || $record->status !== $expectedStatus
                    || $record->propertyCountItems()->where('property_assignment_id', $current->id)->exists()
                    || ! Employee::whereKey($prior->employee_id)->exists()) {
                    throw ValidationException::withMessages(['document' => 'Later custody or physical count activity, an archived prior custodian, or inconsistent property status prevents reversal.']);
                }
                $priorAssignments[$record->id] = $prior;
            }
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['document_date']);
            $reversal = Document::create([
                'type' => 'REV', 'document_number' => $this->numbers->next('REV', $date),
                'document_date' => $date, 'fund_id' => $document->fund_id, 'office_id' => $document->office_id,
                'entity_name' => $document->entity_name, 'fund_cluster' => $document->fund_cluster,
                'responsibility_center_code' => $document->responsibility_center_code,
                'reverses_document_id' => $document->id, 'reversal_reason' => $data['reason'],
                'status' => 'draft', 'created_by' => $user->id,
            ]);
            $signatory = Employee::findOrFail($data['signatory_id']);
            $reversal->signatories()->create([
                'employee_id' => $signatory->id, 'role' => 'authorized_by',
                'name' => $signatory->name, 'position' => $signatory->position,
            ]);
            foreach ($records as $record) {
                $prior = $priorAssignments[$record->id];
                $reversal->propertyDocumentItems()->create(['property_record_id' => $record->id]);
                $record->assignments()->create([
                    'employee_id' => $prior->employee_id, 'office_id' => $prior->office_id,
                    'document_id' => $reversal->id, 'assigned_at' => $date,
                ]);
                $record->update(['status' => in_array($document->type, ['ICS', 'PAR'], true) ? 'available' : 'issued']);
            }
            $reversal->update(['status' => 'posted', 'posted_at' => now()]);

            return $reversal;
        }));
    }
}
