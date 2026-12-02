<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\PhysicalCount;
use App\Models\PropertyRecord;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Activitylog\Support\CauserResolver;

class SemiExpendableCountService
{
    public function __construct(private DocumentNumberService $numbers) {}

    public function records(int $fundId, int $officeId, bool $lock = false): Collection
    {
        $query = PropertyRecord::where('fund_id', $fundId)
            ->whereIn('classification', ['semi_expendable_low', 'semi_expendable_high'])
            ->whereIn('status', ['available', 'issued', 'damaged'])->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get()->filter(function ($record) use ($officeId, $lock): bool {
            $query = $record->assignments()->orderByDesc('id');
            if ($lock) {
                $query->lockForUpdate();
            }
            $assignment = $query->first();
            if ($assignment === null) {
                throw new RuntimeException('A property record has no custody history and requires reconciliation.');
            }
            $record->setRelation('currentAssignment', $assignment);

            return (int) $assignment->office_id === $officeId;
        })->values();
    }

    public function post(array $data, User $user): PhysicalCount
    {
        $data = Validator::make($data, [
            'count_date' => ['required', 'date_format:Y-m-d'],
            'fund_id' => ['required', 'integer', Rule::exists('funds', 'id')->whereNull('deleted_at')],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'counted_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'items' => ['required', 'array', 'min:1'],
            'items.*.property_record_id' => ['required', 'integer', 'distinct'],
            'items.*.assignment_id' => ['required', 'integer'],
            'items.*.found' => ['required', 'boolean'],
            'items.*.remarks' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($data, $user): PhysicalCount {
            $fund = Fund::whereKey($data['fund_id'])->lockForUpdate()->firstOrFail();
            $records = $this->records($fund->id, (int) $data['office_id'], true)->keyBy('id');
            if ($records->count() !== count($data['items'])) {
                throw ValidationException::withMessages(['items' => 'The office inventory changed; reload the count before posting.']);
            }
            foreach ($data['items'] as $line) {
                $record = $records->get($line['property_record_id']);
                if (! $record || (int) $record->currentAssignment->id !== (int) $line['assignment_id']
                    || $record->currentAssignment->assigned_at->format('Y-m-d') > $data['count_date']) {
                    throw ValidationException::withMessages(['items' => 'Custody changed or the count date precedes a custody assignment; reload the count.']);
                }
            }
            $entityName = Setting::where('key', 'entity_name')->value('value');
            if (! is_string($entityName) || $entityName === '') {
                throw new RuntimeException('Entity name is not configured.');
            }
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['count_date']);
            $document = Document::create([
                'type' => 'RPCSP', 'document_number' => $this->numbers->next('RPCSP', $date),
                'document_date' => $date, 'fund_id' => $fund->id, 'office_id' => $data['office_id'],
                'entity_name' => $entityName, 'fund_cluster' => $fund->fund_cluster,
                'responsibility_center_code' => $data['responsibility_center_code'], 'status' => 'draft', 'created_by' => $user->id,
            ]);
            $employee = Employee::findOrFail($data['counted_by']);
            $document->signatories()->create([
                'employee_id' => $employee->id, 'role' => 'counted_by', 'name' => $employee->name, 'position' => $employee->position,
            ]);
            $count = PhysicalCount::create(['document_id' => $document->id, 'count_date' => $date]);
            foreach ($data['items'] as $line) {
                $count->propertyItems()->create([
                    'property_record_id' => $line['property_record_id'], 'property_assignment_id' => $line['assignment_id'],
                    'found' => $line['found'], 'remarks' => $line['remarks'] ?? null,
                ]);
            }
            $document->update(['status' => 'posted', 'posted_at' => now()]);

            return $count;
        }));
    }

    public function reverse(PhysicalCount $count, array $data, User $user): Document
    {
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:2000'],
            'signatory_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
        ])->validate();

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($count, $data, $user): Document {
            $document = Document::whereKey($count->document_id)->lockForUpdate()->firstOrFail();
            if ($document->type !== 'RPCSP' || $document->status !== 'posted' || $document->reversals()->exists()
                || $data['document_date'] < $document->document_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['document' => 'Only an unreversed posted RPCSP can be reversed on or after its date.']);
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
            $reversal->update(['status' => 'posted', 'posted_at' => now()]);

            return $reversal;
        }));
    }
}
