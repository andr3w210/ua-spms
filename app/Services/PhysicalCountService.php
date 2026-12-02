<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\PhysicalCount;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Activitylog\Support\CauserResolver;

class PhysicalCountService
{
    public function __construct(private DocumentNumberService $numbers, private StockService $stock) {}

    public function create(array $data, User $user): PhysicalCount
    {
        $data = Validator::make($data, [
            'count_date' => ['required', 'date_format:Y-m-d'],
            'fund_id' => ['required', 'integer', Rule::exists('funds', 'id')->whereNull('deleted_at')],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'counted_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'approved_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:250'],
            'items.*.item_id' => ['required', 'integer', 'distinct', Rule::exists('items', 'id')->whereNull('deleted_at')],
            'items.*.counted_quantity' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/'],
            'items.*.adjustment_unit_cost' => ['nullable', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'items.*.valuation_basis' => ['nullable', 'string', 'max:2000'],
            'items.*.remarks' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($data, $user): PhysicalCount {
            $fund = Fund::findOrFail($data['fund_id']);
            $this->stock->lockStock($fund->id, array_column($data['items'], 'item_id'));
            $entityName = Setting::where('key', 'entity_name')->value('value');
            if (! is_string($entityName) || $entityName === '') {
                throw new LogicException('Entity name is not configured.');
            }
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['count_date']);
            $document = Document::create([
                'type' => 'RPCI', 'document_number' => $this->numbers->next('RPCI', $date),
                'document_date' => $date, 'fund_id' => $fund->id, 'office_id' => $data['office_id'],
                'entity_name' => $entityName, 'fund_cluster' => $fund->fund_cluster,
                'responsibility_center_code' => $data['responsibility_center_code'],
                'status' => 'draft', 'created_by' => $user->id,
            ]);
            foreach (['counted_by', 'approved_by'] as $role) {
                $employee = Employee::findOrFail($data[$role]);
                $document->signatories()->create([
                    'employee_id' => $employee->id, 'role' => $role,
                    'name' => $employee->name, 'position' => $employee->position,
                ]);
            }
            $count = PhysicalCount::create(['document_id' => $document->id, 'count_date' => $date, 'remarks' => $data['remarks'] ?? null]);
            foreach ($data['items'] as $index => $line) {
                $history = $this->stock->movementsForUpdate($fund->id, $line['item_id'], $data['count_date']);
                $balance = '0.000';
                foreach ($history as $movement) {
                    $balance = bcadd($balance, (string) $movement->quantity, 3);
                }
                if (bccomp($balance, '0', 3) < 0) {
                    throw new LogicException('The recorded stock balance is negative and requires reconciliation.');
                }
                if (bccomp($line['counted_quantity'], $balance, 3) > 0
                    && (! isset($line['adjustment_unit_cost']) || empty($line['valuation_basis']))) {
                    throw ValidationException::withMessages(["items.$index.adjustment_unit_cost" => 'Surpluses require a documented unit cost and valuation basis.']);
                }
                $count->items()->create([
                    'item_id' => $line['item_id'], 'recorded_quantity' => $balance,
                    'counted_quantity' => $line['counted_quantity'], 'last_movement_id' => $history->last()?->id,
                    'adjustment_unit_cost' => $line['adjustment_unit_cost'] ?? null,
                    'valuation_basis' => $line['valuation_basis'] ?? null, 'remarks' => $line['remarks'] ?? null,
                ]);
            }

            return $count;
        }));
    }

    public function submit(PhysicalCount $count, User $user): void
    {
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($count): void {
            $document = Document::whereKey($count->document_id)->lockForUpdate()->firstOrFail();
            if ($document->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Only a draft count can be submitted.']);
            }
            $document->update(['status' => 'submitted']);
        }));
    }

    public function approve(PhysicalCount $count, string $adjustmentDate, User $user): void
    {
        Validator::make(['adjustment_date' => $adjustmentDate], ['adjustment_date' => ['required', 'date_format:Y-m-d']])->validate();
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($count, $adjustmentDate, $user): void {
            $document = Document::whereKey($count->document_id)->lockForUpdate()->firstOrFail();
            if ($document->status !== 'submitted' || $adjustmentDate < $document->document_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['status' => 'A submitted count and an adjustment date on or after the count date are required.']);
            }
            $count = PhysicalCount::whereKey($count->id)->lockForUpdate()->firstOrFail();
            $lines = $count->items()->orderBy('id')->lockForUpdate()->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'The count has no items.']);
            }
            $this->stock->lockStock($document->fund_id, $lines->pluck('item_id')->all());
            foreach ($lines as $line) {
                $history = $this->stock->movementsForUpdate($document->fund_id, $line->item_id, $adjustmentDate);
                if ((int) ($history->last()?->id ?? 0) !== (int) ($line->last_movement_id ?? 0)) {
                    throw ValidationException::withMessages(['items' => 'Stock changed after the count; create a new physical count.']);
                }
            }
            $changed = $lines->filter(fn ($line) => bccomp((string) $line->counted_quantity, (string) $line->recorded_quantity, 3) !== 0);
            if ($changed->isNotEmpty()) {
                $date = CarbonImmutable::createFromFormat('!Y-m-d', $adjustmentDate);
                $adjustment = Document::create([
                    'type' => 'ADJ', 'document_number' => $this->numbers->next('ADJ', $date),
                    'document_date' => $date, 'fund_id' => $document->fund_id, 'office_id' => $document->office_id,
                    'entity_name' => $document->entity_name, 'fund_cluster' => $document->fund_cluster,
                    'responsibility_center_code' => $document->responsibility_center_code,
                    'status' => 'draft', 'created_by' => $user->id,
                ]);
                $signatory = $document->signatories()->where('role', 'approved_by')->firstOrFail();
                $adjustment->signatories()->create([
                    'employee_id' => $signatory->employee_id, 'role' => 'approved_by',
                    'name' => $signatory->name, 'position' => $signatory->position,
                ]);
                foreach ($changed as $line) {
                    $variance = bcsub((string) $line->counted_quantity, (string) $line->recorded_quantity, 3);
                    if (bccomp($variance, '0', 3) > 0) {
                        if ($line->adjustment_unit_cost === null || ! $line->valuation_basis) {
                            throw ValidationException::withMessages(['items' => 'Surplus valuation is missing.']);
                        }
                        $this->stock->receive($adjustment, $line->item_id, $variance, (string) $line->adjustment_unit_cost);
                    } else {
                        $this->stock->issue($adjustment, $line->item_id, bcsub('0', $variance, 3));
                    }
                }
                $adjustment->update(['status' => 'posted', 'posted_at' => now()]);
                $count->update(['adjustment_document_id' => $adjustment->id]);
            }
            $document->update(['status' => 'posted', 'posted_at' => now()]);
        }));
    }
}
