<?php

namespace App\Services;

use App\Enums\ItemClassification;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Iar;
use App\Models\PropertyReconciliation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

class SemiExpendableReconciliationService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private SemiExpendableReceiptService $receipts,
        private PpeReceiptService $ppeReceipts,
    ) {}

    public function reconcile(Iar $iar, array $data, User $user): Document
    {
        return $this->reconcileProperty($iar, $data, $user, false);
    }

    public function reconcilePpe(Iar $iar, array $data, User $user): Document
    {
        return $this->reconcileProperty($iar, $data, $user, true);
    }

    private function reconcileProperty(Iar $iar, array $data, User $user, bool $ppe): Document
    {
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'custodian_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'reason' => ['required', 'string', 'max:2000'],
        ])->validate();

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($iar, $data, $user, $ppe): Document {
            $original = Document::whereKey($iar->document_id)->lockForUpdate()->firstOrFail();
            if ($original->status !== 'posted' || $original->reversals()->exists()
                || $data['document_date'] < $original->document_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['document_date' => 'The IAR must be posted and unreversed, and reconciliation cannot precede receipt.']);
            }
            Fund::whereKey($original->fund_id)->lockForUpdate()->firstOrFail();
            $lines = $iar->items()->with('purchaseOrderItem')->orderBy('id')->lockForUpdate()->get()
                ->filter(fn ($line) => $line->purchaseOrderItem && in_array($line->purchaseOrderItem->classification, $ppe
                    ? [ItemClassification::Ppe]
                    : [ItemClassification::SemiExpendableLow, ItemClassification::SemiExpendableHigh], true));
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'This IAR has no matching property lines.']);
            }
            $pending = $lines->filter(fn ($line) => ! $line->propertyRecords()->withTrashed()->exists());
            foreach ($lines->diff($pending) as $line) {
                if (bccomp((string) $line->propertyRecords()->withTrashed()->count(), (string) $line->quantity, 3) !== 0) {
                    throw ValidationException::withMessages(['items' => 'A line has an incomplete set of property records and requires manual review.']);
                }
            }
            if ($pending->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'All matching property lines have already been reconciled.']);
            }
            $custodian = Employee::findOrFail($data['custodian_id']);
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['document_date']);
            $reconciliation = Document::create([
                'type' => 'RECON', 'document_number' => $this->numbers->next('RECON', $date),
                'document_date' => $date, 'fund_id' => $original->fund_id, 'office_id' => $custodian->office_id,
                'entity_name' => $original->entity_name, 'fund_cluster' => $original->fund_cluster,
                'responsibility_center_code' => $original->responsibility_center_code,
                'status' => 'draft', 'created_by' => $user->id,
            ]);
            $reconciliation->signatories()->create([
                'employee_id' => $custodian->id, 'role' => 'custodian', 'name' => $custodian->name, 'position' => $custodian->position,
            ]);
            PropertyReconciliation::create(['document_id' => $reconciliation->id, 'iar_id' => $iar->id, 'reason' => $data['reason']]);
            foreach ($pending as $line) {
                if ($ppe) {
                    $this->ppeReceipts->createRecords($line, $original, $custodian, $reconciliation);
                } else {
                    $this->receipts->createRecords($line, $original, $custodian, $reconciliation);
                }
            }
            $reconciliation->update(['status' => 'posted', 'posted_at' => now()]);

            return $reconciliation;
        }));
    }
}
