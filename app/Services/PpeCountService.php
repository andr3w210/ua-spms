<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Item;
use App\Models\PhysicalCount;
use App\Models\PropertyRecord;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Activitylog\Support\CauserResolver;

class PpeCountService
{
    public function __construct(private DocumentNumberService $numbers, private PropertyNumberService $propertyNumbers) {}

    public function records(int $fundId, int $officeId, bool $lock = false): Collection
    {
        $query = PropertyRecord::where('fund_id', $fundId)->where('classification', 'ppe')
            ->whereIn('status', ['available', 'issued', 'damaged'])->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get()->filter(function (PropertyRecord $record) use ($officeId, $lock): bool {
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

    public function create(array $data, User $user): PhysicalCount
    {
        Gate::forUser($user)->authorize('create', PropertyRecord::class);
        $data = Validator::make($data, [
            'count_date' => ['required', 'date_format:Y-m-d'],
            'fund_id' => ['required', 'integer', Rule::exists('funds', 'id')->whereNull('deleted_at')],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'counted_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'items' => ['sometimes', 'array'],
            'items.*.property_record_id' => ['required', 'integer', 'distinct'],
            'items.*.assignment_id' => ['required', 'integer'],
            'items.*.found' => ['required', 'boolean'],
            'items.*.remarks' => ['nullable', 'string', 'max:2000'],
            'surpluses' => ['sometimes', 'array'],
            'surpluses.*.item_id' => ['required', 'integer', Rule::exists('items', 'id')->whereNull('deleted_at')],
            'surpluses.*.custodian_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'surpluses.*.acquisition_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:count_date'],
            'surpluses.*.valuation' => ['required', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/', 'numeric', 'gt:0'],
            'surpluses.*.valuation_basis' => ['required', 'string', 'max:2000'],
            'surpluses.*.evidence' => ['required', 'string', 'max:2000'],
        ])->validate();
        $data['items'] = $data['items'] ?? [];
        $data['surpluses'] = $data['surpluses'] ?? [];
        if ($data['items'] === [] && $data['surpluses'] === []) {
            throw ValidationException::withMessages(['items' => 'The count must contain a recorded item or a documented surplus.']);
        }

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($data, $user): PhysicalCount {
            $fund = Fund::whereKey($data['fund_id'])->lockForUpdate()->firstOrFail();
            $records = $this->records($fund->id, (int) $data['office_id'], true)->keyBy('id');
            if ($records->count() !== count($data['items'])) {
                throw ValidationException::withMessages(['items' => 'The office inventory changed; reload the count.']);
            }
            foreach ($data['items'] as $line) {
                $record = $records->get($line['property_record_id']);
                if (! $record || (int) $record->currentAssignment->id !== (int) $line['assignment_id']
                    || $record->currentAssignment->assigned_at->format('Y-m-d') > $data['count_date']
                    || $record->propertyCountItems()->whereHas('physicalCount', fn ($query) => $query->where('count_date', '>', $data['count_date']))->exists()) {
                    throw ValidationException::withMessages(['items' => 'Custody changed or the count predates custody; reload the count.']);
                }
                foreach ($data['surpluses'] as $index => $line) {
                    $item = Item::with('category')->findOrFail($line['item_id']);
                    $custodian = Employee::findOrFail($line['custodian_id']);
                    if ($item->category->trashed() || $item->category->type !== 'property'
                        || (int) $custodian->office_id !== (int) $data['office_id']) {
                        throw ValidationException::withMessages(["surpluses.$index.item_id" => 'The item must have an active property category and its custodian must belong to the counted office.']);
                    }
                }
            }
            $entityName = Setting::where('key', 'entity_name')->value('value');
            if (! is_string($entityName) || $entityName === '') {
                throw new RuntimeException('Entity name is not configured.');
            }
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['count_date']);
            $document = Document::create([
                'type' => 'RPCPPE', 'document_number' => $this->numbers->next('RPCPPE', $date),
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
                    'status_at_count' => $records[$line['property_record_id']]->status,
                    'found' => $line['found'], 'remarks' => $line['remarks'] ?? null,
                ]);
            }
            foreach ($data['surpluses'] as $line) {
                $count->ppeSurpluses()->create($line);
            }

            return $count;
        }));
    }

    public function submit(PhysicalCount $count, User $user): void
    {
        Gate::forUser($user)->authorize('create', PropertyRecord::class);
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($count, $user): void {
            $document = Document::whereKey($count->document_id)->lockForUpdate()->firstOrFail();
            if ($document->type !== 'RPCPPE' || $document->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Only a draft RPCPPE can be submitted.']);
            }
            $count = PhysicalCount::whereKey($count->id)->lockForUpdate()->firstOrFail();
            $count->update(['submitted_by_user_id' => $user->id]);
            $document->update(['status' => 'submitted']);
        }));
    }

    public function approve(PhysicalCount $count, string $adjustmentDate, User $user): void
    {
        Validator::make(['adjustment_date' => $adjustmentDate], ['adjustment_date' => ['required', 'date_format:Y-m-d']])->validate();
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($count, $adjustmentDate, $user): void {
            $document = Document::whereKey($count->document_id)->lockForUpdate()->firstOrFail();
            $count = PhysicalCount::whereKey($count->id)->lockForUpdate()->firstOrFail();
            $count->setRelation('document', $document);
            Gate::forUser($user)->authorize('approveCount', [PropertyRecord::class, $count]);
            if ($document->type !== 'RPCPPE' || $document->status !== 'submitted'
                || $adjustmentDate < $document->document_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['status' => 'A submitted RPCPPE and a valid adjustment date are required.']);
            }
            $approver = $user->employee;
            if (! $approver || $approver->trashed()
                || $document->signatories()->where('role', 'counted_by')->where('employee_id', $approver->id)->exists()) {
                throw ValidationException::withMessages(['signatory' => 'The approver must have a linked active employee distinct from the counter.']);
            }
            Fund::whereKey($document->fund_id)->lockForUpdate()->firstOrFail();
            $records = $this->records($document->fund_id, $document->office_id, true)->keyBy('id');
            $lines = $count->propertyItems()->orderBy('id')->lockForUpdate()->get();
            $surpluses = $count->ppeSurpluses()->orderBy('id')->lockForUpdate()->get();
            if (($lines->isEmpty() && $surpluses->isEmpty()) || $records->count() !== $lines->count()) {
                throw ValidationException::withMessages(['items' => 'The inventory changed; prepare a new count.']);
            }
            foreach ($lines as $line) {
                $record = $records->get($line->property_record_id);
                if (! $record || (int) $record->currentAssignment->id !== (int) $line->property_assignment_id
                    || $record->status !== $line->status_at_count
                    || $record->propertyCountItems()->where('id', '>', $line->id)->exists()) {
                    throw ValidationException::withMessages(['items' => 'Property or custody changed; prepare a new count.']);
                }
                foreach ($surpluses as $surplus) {
                    $item = Item::with('category')->find($surplus->item_id);
                    $custodian = Employee::find($surplus->custodian_id);
                    if (! $item || ! $item->category || $item->category->trashed() || $item->category->type !== 'property'
                        || ! $custodian || (int) $custodian->office_id !== (int) $document->office_id
                        || $surplus->property_record_id !== null) {
                        throw ValidationException::withMessages(['surpluses' => 'Surplus item or custodian changed; prepare a new count.']);
                    }
                }
            }
            $document->signatories()->create([
                'employee_id' => $approver->id, 'role' => 'approved_by', 'name' => $approver->name, 'position' => $approver->position,
            ]);
            $missing = $lines->filter(fn ($line) => ! $line->found);
            if ($missing->isNotEmpty() || $surpluses->isNotEmpty()) {
                $date = CarbonImmutable::createFromFormat('!Y-m-d', $adjustmentDate);
                $adjustment = Document::create([
                    'type' => 'PADJ', 'document_number' => $this->numbers->next('PADJ', $date),
                    'document_date' => $date, 'fund_id' => $document->fund_id, 'office_id' => $document->office_id,
                    'entity_name' => $document->entity_name, 'fund_cluster' => $document->fund_cluster,
                    'responsibility_center_code' => $document->responsibility_center_code, 'status' => 'draft', 'created_by' => $user->id,
                ]);
                $adjustment->signatories()->create([
                    'employee_id' => $approver->id, 'role' => 'approved_by', 'name' => $approver->name, 'position' => $approver->position,
                ]);
                foreach ($missing as $line) {
                    $record = $records[$line->property_record_id];
                    $adjustment->propertyDocumentItems()->create(['property_record_id' => $record->id]);
                    $record->update(['status' => 'missing']);
                }
                foreach ($surpluses as $surplus) {
                    $custodian = Employee::findOrFail($surplus->custodian_id);
                    $record = PropertyRecord::create([
                        'item_id' => $surplus->item_id, 'fund_id' => $document->fund_id,
                        'property_number' => $this->propertyNumbers->nextPpe((int) $surplus->acquisition_date->format('Y')),
                        'classification' => 'ppe', 'acquisition_date' => $surplus->acquisition_date,
                        'acquisition_cost' => $surplus->valuation, 'status' => 'available',
                    ]);
                    $adjustment->propertyDocumentItems()->create(['property_record_id' => $record->id]);
                    $record->assignments()->create([
                        'employee_id' => $custodian->id, 'office_id' => $document->office_id,
                        'document_id' => $adjustment->id, 'assigned_at' => $date,
                    ]);
                    $surplus->update(['property_record_id' => $record->id]);
                }
                $adjustment->update(['status' => 'posted', 'posted_at' => now()]);
                $count->update(['adjustment_document_id' => $adjustment->id]);
            }
            $document->update(['status' => 'posted', 'posted_at' => now()]);
        }));
    }

    public function reverseAdjustment(PhysicalCount $count, array $data, User $user): Document
    {
        Gate::forUser($user)->authorize('create', PropertyRecord::class);
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:2000'],
            'signatory_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
        ])->validate();

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($count, $data, $user): Document {
            $document = Document::whereKey($count->document_id)->lockForUpdate()->firstOrFail();
            $count = PhysicalCount::whereKey($count->id)->lockForUpdate()->firstOrFail();
            $adjustment = Document::whereKey($count->adjustment_document_id)->lockForUpdate()->firstOrFail();
            if ($document->type !== 'RPCPPE' || $document->status !== 'posted' || $adjustment->type !== 'PADJ'
                || $adjustment->status !== 'posted' || $adjustment->reversals()->exists()
                || $data['document_date'] < $adjustment->document_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['document' => 'Only an unreversed posted adjustment can be reversed on or after its date.']);
            }
            Fund::whereKey($document->fund_id)->lockForUpdate()->firstOrFail();
            $lines = $count->propertyItems()->where('found', false)->orderBy('property_record_id')->lockForUpdate()->get();
            $surpluses = $count->ppeSurpluses()->orderBy('id')->lockForUpdate()->get();
            $ids = $lines->pluck('property_record_id')->merge($surpluses->pluck('property_record_id'));
            $records = PropertyRecord::whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($ids->isEmpty() || $ids->contains(null) || $records->count() !== $ids->count()) {
                throw ValidationException::withMessages(['items' => 'Adjustment property records are missing.']);
            }
            foreach ($lines as $line) {
                $record = $records[$line->property_record_id];
                $assignment = $record->assignments()->orderByDesc('id')->lockForUpdate()->first();
                if ($record->status !== 'missing' || ! $assignment || (int) $assignment->id !== (int) $line->property_assignment_id
                    || ! in_array($line->status_at_count, ['available', 'issued', 'damaged'], true)
                    || $record->propertyCountItems()->where('id', '>', $line->id)->exists()) {
                    throw ValidationException::withMessages(['items' => 'Later property or count activity prevents reversal.']);
                }
                foreach ($surpluses as $surplus) {
                    $record = $records[$surplus->property_record_id];
                    $assignment = $record->assignments()->orderByDesc('id')->lockForUpdate()->first();
                    if ($record->status !== 'available' || ! $assignment || (int) $assignment->document_id !== (int) $adjustment->id
                        || $record->assignments()->count() !== 1 || $record->propertyCountItems()->exists()
                        || $record->depreciationEntries()->exists()) {
                        throw ValidationException::withMessages(['items' => 'Later activity on a surplus property prevents reversal.']);
                    }
                }
            }
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['document_date']);
            $reversal = Document::create([
                'type' => 'REV', 'document_number' => $this->numbers->next('REV', $date),
                'document_date' => $date, 'fund_id' => $document->fund_id, 'office_id' => $document->office_id,
                'entity_name' => $document->entity_name, 'fund_cluster' => $document->fund_cluster,
                'responsibility_center_code' => $document->responsibility_center_code,
                'reverses_document_id' => $adjustment->id, 'reversal_reason' => $data['reason'],
                'status' => 'draft', 'created_by' => $user->id,
            ]);
            $signatory = Employee::findOrFail($data['signatory_id']);
            $reversal->signatories()->create([
                'employee_id' => $signatory->id, 'role' => 'authorized_by', 'name' => $signatory->name, 'position' => $signatory->position,
            ]);
            foreach ($lines as $line) {
                $record = $records[$line->property_record_id];
                $reversal->propertyDocumentItems()->create(['property_record_id' => $record->id]);
                $record->update(['status' => $line->status_at_count]);
            }
            foreach ($surpluses as $surplus) {
                $record = $records[$surplus->property_record_id];
                $reversal->propertyDocumentItems()->create(['property_record_id' => $record->id]);
                $record->update(['status' => 'reversed']);
            }
            $reversal->update(['status' => 'posted', 'posted_at' => now()]);

            return $reversal;
        }));
    }
}
