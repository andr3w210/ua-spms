<?php

namespace App\Services;

use App\Enums\ItemClassification;
use App\Models\Document;
use App\Models\Employee;
use App\Models\IarItem;
use App\Models\PropertyRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class SemiExpendableReceiptService
{
    public function __construct(private PropertyNumberService $numbers) {}

    public function createRecords(IarItem $line, Document $document, Employee $custodian, ?Document $custodyDocument = null): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Property receipt must run inside the IAR transaction.');
        }
        $classification = $line->purchaseOrderItem->classification;
        if (! in_array($classification, [ItemClassification::SemiExpendableLow, ItemClassification::SemiExpendableHigh], true)) {
            throw new LogicException('Only semi-expendable lines can create semi-expendable property.');
        }
        if (bccomp((string) $line->quantity, '0', 3) <= 0
            || bccomp((string) $line->quantity, bcadd((string) $line->quantity, '0', 0), 3) !== 0) {
            throw ValidationException::withMessages(['items' => 'Semi-expendable quantities must be positive whole numbers.']);
        }
        if ($line->propertyRecords()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['items' => 'Property records already exist for this IAR line.']);
        }
        if ($custodian->trashed()) {
            throw ValidationException::withMessages(['receiver' => 'The receiving custodian is archived; select an active custodian.']);
        }

        $custodyDocument ??= $document;
        $remaining = bcadd((string) $line->quantity, '0', 0);
        while (bccomp($remaining, '0', 0) > 0) {
            $record = PropertyRecord::create([
                'item_id' => $line->item_id, 'fund_id' => $document->fund_id, 'iar_item_id' => $line->id,
                'property_number' => $this->numbers->nextSemiExpendable((int) $document->document_date->format('Y')),
                'classification' => $classification->value, 'acquisition_date' => $document->document_date,
                'acquisition_cost' => $line->unit_cost, 'status' => 'available',
            ]);
            $record->assignments()->create([
                'employee_id' => $custodian->id, 'office_id' => $custodian->office_id,
                'document_id' => $custodyDocument->id, 'assigned_at' => $custodyDocument->document_date,
            ]);
            $remaining = bcsub($remaining, '1', 0);
        }
    }
}
