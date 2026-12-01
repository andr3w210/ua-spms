<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Ris;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RisService
{
    public function __construct(private DocumentNumberService $numbers, private StockService $stock) {}

    public function create(array $data, User $user): Ris
    {
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'fund_id' => ['required', 'integer', Rule::exists('funds', 'id')->whereNull('deleted_at')],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'purpose' => ['required', 'string', 'max:2000'],
            'requested_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'approved_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'issued_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'received_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'items' => ['required', 'array', 'min:1', 'max:250'],
            'items.*.item_id' => ['required', 'integer', 'distinct', Rule::exists('items', 'id')->whereNull('deleted_at')],
            'items.*.quantity_requested' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/', 'numeric', 'gt:0'],
        ])->validate();

        return DB::transaction(function () use ($data, $user): Ris {
            $fund = Fund::findOrFail($data['fund_id']);
            $entityName = Setting::where('key', 'entity_name')->value('value');
            if (! is_string($entityName) || $entityName === '') {
                throw new \RuntimeException('Entity name is not configured.');
            }
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['document_date']);
            $document = Document::create([
                'type' => 'RIS', 'document_number' => $this->numbers->next('RIS', $date),
                'document_date' => $date, 'fund_id' => $fund->id, 'office_id' => $data['office_id'],
                'entity_name' => $entityName, 'fund_cluster' => $fund->fund_cluster,
                'responsibility_center_code' => $data['responsibility_center_code'],
                'status' => 'draft', 'created_by' => $user->id,
            ]);
            foreach (['requested_by', 'approved_by', 'issued_by', 'received_by'] as $role) {
                $employee = Employee::findOrFail($data[$role]);
                $document->signatories()->create([
                    'employee_id' => $employee->id, 'role' => $role,
                    'name' => $employee->name, 'position' => $employee->position,
                ]);
            }
            $ris = Ris::create(['document_id' => $document->id, 'purpose' => $data['purpose']]);
            foreach ($data['items'] as $item) {
                $ris->items()->create(['item_id' => $item['item_id'], 'quantity_requested' => $item['quantity_requested']]);
            }

            return $ris;
        });
    }

    public function advance(Ris $ris, string $next): void
    {
        DB::transaction(function () use ($ris, $next): void {
            $document = Document::whereKey($ris->document_id)->lockForUpdate()->firstOrFail();
            $allowed = ['draft' => 'submitted', 'submitted' => 'approved'];
            if (($allowed[$document->status] ?? null) !== $next) {
                throw ValidationException::withMessages(['status' => 'Invalid RIS status transition.']);
            }
            $document->update(['status' => $next]);
        });
    }

    public function issue(Ris $ris, array $quantities): void
    {
        DB::transaction(function () use ($ris, $quantities): void {
            $document = Document::whereKey($ris->document_id)->lockForUpdate()->firstOrFail();
            if ($document->status !== 'approved') {
                throw ValidationException::withMessages(['status' => 'The RIS must be approved before issuance.']);
            }
            $lines = $ris->items()->orderBy('id')->lockForUpdate()->get();
            if ($lines->isEmpty() || count($quantities) !== $lines->count()) {
                throw ValidationException::withMessages(['items' => 'Enter an issued quantity for every RIS line.']);
            }
            $this->stock->lockStock($document->fund_id, $lines->pluck('item_id')->all());
            $anyIssued = false;
            foreach ($lines as $line) {
                $quantity = $quantities[$line->id] ?? null;
                if (! is_string($quantity) && ! is_int($quantity)) {
                    throw ValidationException::withMessages(['items' => 'Enter a valid issued quantity for every line.']);
                }
                $quantity = (string) $quantity;
                if (! preg_match('/^\d{1,9}(?:\.\d{1,3})?$/', $quantity)
                    || bccomp($quantity, (string) $line->quantity_requested, 3) > 0) {
                    throw ValidationException::withMessages(['items' => 'Issued quantity must be nonnegative and cannot exceed the requested quantity.']);
                }
                if (bccomp($quantity, '0', 3) > 0) {
                    $this->stock->issue($document, $line->item_id, $quantity, $line->id);
                    $anyIssued = true;
                }
                $line->update(['quantity_issued' => $quantity]);
            }
            if (! $anyIssued) {
                throw ValidationException::withMessages(['items' => 'At least one quantity must be issued.']);
            }
            $document->update(['status' => 'posted', 'posted_at' => now()]);
        });
    }
}
