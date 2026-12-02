<?php

namespace App\Services;

use App\Enums\PurchaseOrderStatus;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\PropertyRecord;
use App\Models\PurchaseOrder;
use App\Models\StockAllocation;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

class DocumentReversalService
{
    public function __construct(private DocumentNumberService $numbers, private StockService $stock) {}

    public function reverse(Document $original, array $data, User $user): Document
    {
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:2000'],
            'signatory_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
        ])->validate();

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($original, $data, $user): Document {
            $document = Document::whereKey($original->id)->lockForUpdate()->firstOrFail();
            if ($document->status !== 'posted' || ! in_array($document->type, ['IAR', 'RIS', 'ADJ', 'WMR'], true)
                || $document->reverses_document_id !== null || $document->reversals()->exists()) {
                throw ValidationException::withMessages(['document' => 'Only an unreversed posted IAR, RIS, WMR or adjustment can be reversed.']);
            }
            if ($data['document_date'] < $document->document_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['document_date' => 'The reversal cannot precede the original document.']);
            }
            $po = null;
            $poLines = collect();
            $iarLines = collect();
            $propertyRecords = collect();
            if ($document->type === 'IAR') {
                $iar = $document->iar()->firstOrFail();
                if (! $iar->purchase_order_id) {
                    throw ValidationException::withMessages(['document' => 'Legacy receipts without a PO cannot be reversed here.']);
                }
                $po = PurchaseOrder::whereKey($iar->purchase_order_id)->lockForUpdate()->firstOrFail();
                $poLines = $po->items()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $iarLines = $iar->items()->orderBy('id')->lockForUpdate()->get();
                Fund::whereKey($document->fund_id)->lockForUpdate()->firstOrFail();
                $propertyRecords = PropertyRecord::withTrashed()->whereIn('iar_item_id', $iarLines->modelKeys())
                    ->orderBy('id')->lockForUpdate()->get();
                foreach ($propertyRecords as $property) {
                    if ($property->trashed() || $property->status !== 'available'
                        || ! in_array($property->classification, ['semi_expendable_low', 'semi_expendable_high', 'ppe'], true)
                        || $property->assignments()->count() !== 1
                        || ($property->classification === 'ppe' && $property->assignments()->where('document_id', '!=', $document->id)->exists())
                        || $property->propertyCountItems()->exists()
                        || $property->depreciationEntries()->exists()
                        || $property->assignments()->where('assigned_at', '>', $data['document_date'])->exists()) {
                        throw ValidationException::withMessages(['document' => 'Property has subsequent custody or other activity and cannot be reversed with this IAR.']);
                    }
                }
            }
            $movements = $document->stockMovements()->orderBy('item_id')->orderBy('id')->get();
            $this->stock->lockStock($document->fund_id, $movements->pluck('item_id')->all());
            $movements = $document->stockMovements()->orderBy('item_id')->orderBy('id')->lockForUpdate()->get();
            $plannedBalances = [];
            foreach ($movements as $movement) {
                $history = $this->stock->movementsForUpdate($document->fund_id, $movement->item_id, $data['document_date']);
                if (! array_key_exists($movement->item_id, $plannedBalances)) {
                    $plannedBalances[$movement->item_id] = '0.000';
                    foreach ($history as $entry) {
                        $plannedBalances[$movement->item_id] = bcadd($plannedBalances[$movement->item_id], (string) $entry->quantity, 3);
                    }
                }
                $plannedBalances[$movement->item_id] = bcsub($plannedBalances[$movement->item_id], (string) $movement->quantity, 3);
                if (bccomp($plannedBalances[$movement->item_id], '0', 3) < 0) {
                    throw ValidationException::withMessages(['document' => 'The reversal would make stock negative.']);
                }
                $reversedIds = array_map('intval', $history->pluck('reverses_movement_id')->filter()->all());
                if (bccomp((string) $movement->quantity, '0', 3) > 0) {
                    $allocations = StockAllocation::where('receipt_movement_id', $movement->id)->lockForUpdate()->get();
                    foreach ($allocations as $allocation) {
                        if (! in_array((int) $allocation->issue_movement_id, $reversedIds, true)) {
                            throw ValidationException::withMessages(['document' => 'Reverse all issues using this receipt before reversing it.']);
                        }
                    }
                } else {
                    foreach ($history as $later) {
                        if ($later->id > $movement->id && bccomp((string) $later->quantity, '0', 3) < 0
                            && $later->reverses_movement_id === null && ! in_array((int) $later->id, $reversedIds, true)) {
                            throw ValidationException::withMessages(['document' => 'Reverse later issues for this item first to preserve FIFO valuation.']);
                        }
                    }
                }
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
            foreach ($movements as $movement) {
                StockMovement::create([
                    'document_id' => $reversal->id, 'item_id' => $movement->item_id, 'fund_id' => $movement->fund_id,
                    'quantity' => bcsub('0', (string) $movement->quantity, 3), 'unit_cost' => $movement->unit_cost,
                    'movement_date' => $date, 'reverses_movement_id' => $movement->id,
                ]);
            }
            foreach ($propertyRecords as $property) {
                $property->update(['status' => 'reversed']);
            }
            if ($po) {
                foreach ($iarLines as $line) {
                    $poLine = $poLines->get($line->purchase_order_item_id);
                    if (! $poLine || $line->received_before === null
                        || bccomp($poLine->quantity_received, bcadd((string) $line->received_before, (string) $line->quantity, 3), 3) !== 0) {
                        throw ValidationException::withMessages(['document' => 'Reverse later receipts for this PO line first.']);
                    }
                    $poLine->update(['quantity_received' => bcsub($poLine->quantity_received, (string) $line->quantity, 3)]);
                }
                $anyReceived = $poLines->contains(fn ($line) => bccomp($line->quantity_received, '0', 3) > 0);
                if ($po->status !== PurchaseOrderStatus::Cancelled) {
                    $po->update(['status' => $anyReceived ? PurchaseOrderStatus::PartiallyDelivered : PurchaseOrderStatus::Imported]);
                }
            }
            $reversal->update(['status' => 'posted', 'posted_at' => now()]);

            return $reversal;
        }));
    }
}
