<?php

namespace App\Services;

use App\Models\PhysicalCount;
use App\Models\PropertyRecord;
use Illuminate\Database\Eloquent\Collection;

class PropertyReportDataService
{
    public function ppeLedger(PropertyRecord $record): array
    {
        $record->load(['item', 'fund', 'iarItem.iar.document',
            'depreciationEntries' => fn ($query) => $query->whereHas('document', fn ($query) => $query->where('status', 'posted'))
                ->with(['document', 'reversal.document'])->orderBy('period')->orderBy('revision')]);
        $accumulated = '0.00';
        $rows = $record->depreciationEntries->groupBy(fn ($entry) => $entry->period->format('Y-m-d'))
            ->map(function ($entries) use ($record, &$accumulated): array {
                $periodAmount = '0.00';
                $references = [];
                foreach ($entries as $entry) {
                    $periodAmount = bcadd($periodAmount, (string) $entry->amount, 2);
                    $references[] = $entry->document->document_number;
                    if ($entry->reversal?->document?->status === 'posted') {
                        $periodAmount = bcadd($periodAmount, (string) $entry->reversal->amount, 2);
                        $references[] = $entry->reversal->document->document_number;
                    }
                }
                $accumulated = bcadd($accumulated, $periodAmount, 2);

                return [
                    'date' => $entries->first()->period->format('Y-m'),
                    'reference' => implode(', ', $references),
                    'period_depreciation' => $periodAmount,
                    'accumulated_depreciation' => $accumulated,
                    'residual_value' => $record->residual_value === null ? '' : (string) $record->residual_value,
                    'carrying_amount' => bcsub((string) $record->acquisition_cost, $accumulated, 2),
                ];
            })->values();

        return [
            'record' => $record,
            'rows' => $rows,
            'header_document' => $record->depreciationEntries->last()?->document
                ?? $record->assignments()->with('document')->latest('id')->first()?->document
                ?? $record->iarItem?->iar?->document,
            'status_document' => $record->depreciationEntries->last()?->document,
        ];
    }

    public function physicalPropertyCount(PhysicalCount $count): Collection
    {
        $count->loadMissing(['document', 'propertyItems.propertyRecord.item.unit']);
        return $count->propertyItems->map(fn ($line): array => [
            'description' => $line->propertyRecord->item?->description ?: $line->propertyRecord->item?->name,
            'number' => $line->propertyRecord->property_number,
            'unit' => $line->propertyRecord->item?->unit?->abbreviation,
            'value' => (string) $line->propertyRecord->acquisition_cost,
            'balance' => '1',
            'count' => $line->found ? '1' : '0',
            'shortage' => $line->found ? '' : '1',
            'overage' => '',
            'remarks' => $line->remarks,
        ])->values();
    }
}
