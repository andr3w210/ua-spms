<?php

namespace App\Services;

use App\Models\PropertyDocumentItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PropertyRegistryQueryService
{
    public function semiExpendable(array $filters): Builder
    {
        return PropertyDocumentItem::query()
            ->whereHas('propertyRecord', fn (Builder $query) => $query->whereIn('classification', ['semi_expendable_low', 'semi_expendable_high']))
            ->whereHas('document', function (Builder $query) use ($filters): void {
                $query->where('status', 'posted')->where(fn (Builder $query) => $query
                    ->whereIn('type', ['ICS', 'RRSP'])
                    ->orWhereHas('reversedDocument', fn (Builder $query) => $query->whereIn('type', ['ICS', 'RRSP'])));
                $this->applyFilters($query, $filters);
            })->with([
                'document.signatories', 'document.reversedDocument',
                'propertyRecord.item.unit', 'propertyRecord.item.category',
                'propertyRecord.assignments.employee', 'propertyRecord.assignments.office',
                'propertyRecord.assignments.document',
            ]);
    }

    public function ppe(array $filters): Builder
    {
        return PropertyDocumentItem::query()
            ->whereHas('propertyRecord', fn (Builder $query) => $query->where('classification', 'ppe'))
            ->whereHas('document', function (Builder $query) use ($filters): void {
                $query->where('status', 'posted')->where(fn (Builder $query) => $query
                    ->whereIn('type', ['PAR', 'RRPPE', 'PTR'])
                    ->orWhereHas('reversedDocument', fn (Builder $query) => $query->whereIn('type', ['PAR', 'RRPPE', 'PTR'])));
                $this->applyFilters($query, $filters);
            })->with([
                'document.reversedDocument', 'propertyRecord.item',
                'propertyRecord.assignments.office', 'propertyRecord.assignments.document',
            ]);
    }

    public function regspiRows(array $filters): Collection
    {
        return $this->semiExpendable($filters)->latest('id')->get()->map(function ($line): array {
            $document = $line->document;
            $source = $document->type === 'REV' ? $document->reversedDocument : $document;
            $type = $source?->type;
            $isIssued = $type === 'ICS' && $document->type !== 'REV';
            $isReturned = $type === 'RRSP' && $document->type !== 'REV';
            $record = $line->propertyRecord;
            $originalIcs = $record->assignments->first(fn ($assignment) => $assignment->document?->type === 'ICS');

            return [
                'date' => $document->document_date?->format('Y-m-d'),
                'reference' => $document->document_number,
                'ics_number' => $type === 'ICS' ? $source->document_number : ($type === 'RRSP' ? $originalIcs?->document?->document_number : ''),
                'rrsp_number' => $type === 'RRSP' ? $source->document_number : '',
                'number' => $record->property_number,
                'description' => $record->item?->description ?: $record->item?->name,
                'useful_life' => $record->item?->category?->useful_life_months,
                'issued' => $isIssued ? '1.000' : '',
                'returned' => $isReturned ? '1.000' : '',
                'status' => $document->type === 'REV' ? 'Reversed' : ($isReturned ? 'Returned' : ($isIssued ? 'Issued' : '')),
                'office' => $record->assignments->firstWhere('document_id', $document->id)?->office?->name,
                'returned_office' => $isReturned ? $record->assignments->firstWhere('document_id', $document->id)?->office?->name : '',
                'reissued' => '',
                'disposed' => '',
                'balance' => '',
                'amount' => $isIssued ? (string) $record->acquisition_cost : '',
                'remarks' => '',
            ];
        })->values();
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        foreach (['fund_id', 'office_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['from'])) {
            $query->whereDate('document_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('document_date', '<=', $filters['to']);
        }
    }
}
