<?php

namespace App\Services\Pdf;

use App\Models\PhysicalCount;
use App\Models\PropertyRecord;
use App\Models\PropertyDocumentItem;
use App\Models\User;
use App\Support\Pdf\PdfFormStatus;
use App\Support\Pdf\PdfNumberFormatter;
use App\Support\Pdf\PdfOfficeFilter;
use App\Support\Pdf\PdfPagination;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PropertyReportPdfService
{
    public function __construct(private FormPdfService $pdf) {}

    public function card(PropertyRecord $record, User $actor): Response
    {
        Gate::forUser($actor)->authorize('view', $record);
        $record->load(['item.unit', 'fund', 'iarItem.iar.document', 'assignments.office', 'assignments.document.reversedDocument']);
        $balance = '0.000';
        $rows = $record->assignments->sortBy('id')->values()->map(function ($assignment, int $index) use ($record, &$balance): array {
            $document = $assignment->document;
            $source = $document?->type === 'REV' ? $document->reversedDocument : $document;
            $type = $source?->type;
            $receipt = in_array($type, ['IAR', 'RRSP'], true) ? '1.000' : '';
            $issue = in_array($type, ['ICS', 'PAR', 'IIRUP', 'RLSDDP'], true) ? '1.000' : '';
            if ($type === 'PTR') {
                $issue = '1.000';
                $receipt = '1.000';
            }
            if ($document?->type === 'REV') {
                [$receipt, $issue] = [$issue, $receipt];
            }
            if ($receipt !== '') $balance = bcadd($balance, $receipt, 3);
            if ($issue !== '') $balance = bcsub($balance, $issue, 3);

            return [
                'date' => $assignment->assigned_at?->format('Y-m-d'),
                'reference' => $document?->document_number,
                'receipt' => $receipt,
                'issue' => $issue,
                'office' => $assignment->office?->name,
                'balance' => $balance,
                'amount' => $index === 0 ? PdfNumberFormatter::money((string) $record->acquisition_cost) : '',
                'remarks' => $document?->type === 'REV' ? $document->reversal_reason : $assignment->custody_state,
            ];
        })->all();
        $document = $record->assignments->last()?->document ?? $record->iarItem?->iar?->document;
        return $this->pdf->download('pdf.forms.property-card', ['record' => $record, 'headerDocument' => $record->assignments->last()?->document ?? $record->iarItem?->iar?->document, 'pages' => PdfPagination::pages($rows, 20), 'watermark' => $document ? PdfFormStatus::watermark($document->status, $document->type === 'REV' || $document->reversals()->exists()) : null], 'property-card-'.$record->property_number.'.pdf', 'Appendix 69', $record, $actor);
    }

    public function ppeLedger(PropertyRecord $record, User $actor): Response
    {
        Gate::forUser($actor)->authorize('view', $record);
        abort_unless($record->classification === 'ppe', 404);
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
                    'period_depreciation' => PdfNumberFormatter::money($periodAmount),
                    'accumulated_depreciation' => PdfNumberFormatter::money($accumulated),
                    'residual_value' => $record->residual_value === null ? '' : PdfNumberFormatter::money((string) $record->residual_value),
                    'carrying_amount' => PdfNumberFormatter::money(bcsub((string) $record->acquisition_cost, $accumulated, 2)),
                ];
            })->values()->all();
        $document = $record->depreciationEntries->last()?->document;
        return $this->pdf->download('pdf.forms.ppelc', ['record' => $record, 'headerDocument' => $record->depreciationEntries->last()?->document ?? $record->assignments()->with('document')->latest('id')->first()?->document ?? $record->iarItem?->iar?->document, 'pages' => PdfPagination::pages($rows, 20), 'watermark' => $document ? PdfFormStatus::watermark($document->status, $document->reversals()->exists()) : null], 'ppelc-'.$record->property_number.'.pdf', 'PPELC', $record, $actor);
    }

    public function count(PhysicalCount $count, User $actor): Response
    {
        $count->load(['document.office', 'document.fund', 'document.signatories', 'document.reversals', 'propertyItems.propertyRecord.item.unit', 'propertyItems.assignment.employee', 'propertyItems.assignment.office']);
        Gate::forUser($actor)->authorize('viewAny', PropertyRecord::class);
        $ppe = $count->document->type === 'RPCPPE';
        abort_unless($ppe || $count->document->type === 'RPCSP', 404);
        $rows = $count->propertyItems->map(function ($line): array {
            $r = $line->propertyRecord;
            return ['description' => $r->item?->description ?: $r->item?->name, 'number' => $r->property_number, 'unit' => $r->item?->unit?->abbreviation, 'value' => PdfNumberFormatter::money((string) $r->acquisition_cost), 'balance' => '1', 'count' => $line->found ? '1' : '0', 'shortage' => $line->found ? '' : '1', 'overage' => '', 'remarks' => $line->remarks];
        })->all();
        return $this->pdf->download('pdf.forms.rpc-property', ['document' => $count->document, 'count' => $count, 'rows' => $rows, 'pages' => PdfPagination::pages($rows, 18), 'watermark' => PdfFormStatus::watermark($count->document->status, $count->document->reversals->isNotEmpty())], $count->document->document_number.'.pdf', $ppe ? 'Appendix 73' : 'Annex A.8', $count->document, $actor);
    }

    public function regspi(array $filters, User $actor): Response
    {
        Gate::forUser($actor)->authorize('viewAny', PropertyRecord::class);
        $filters = PdfOfficeFilter::restrict($filters, $actor);
        $query = PropertyDocumentItem::whereHas('propertyRecord', fn ($q) => $q->whereIn('classification', ['semi_expendable_low', 'semi_expendable_high']))->whereHas('document', function ($q) use ($filters): void {
            $q->where('status', 'posted')->where(fn ($q) => $q->whereIn('type', ['ICS', 'RRSP'])->orWhereHas('reversedDocument', fn ($q) => $q->whereIn('type', ['ICS', 'RRSP'])));
            foreach (['fund_id', 'office_id'] as $field) if (! empty($filters[$field])) $q->where($field, $filters[$field]);
            if (! empty($filters['from'])) $q->whereDate('document_date', '>=', $filters['from']);
            if (! empty($filters['to'])) $q->whereDate('document_date', '<=', $filters['to']);
        });
        $all = $query->with(['document.reversedDocument', 'propertyRecord.item.unit', 'propertyRecord.assignments.office'])->latest('id')->get();
        $rows = $all->map(function ($line): array {
            $document = $line->document;
            $source = $document->type === 'REV' ? $document->reversedDocument : $document;
            $type = $source?->type;
            $isIssued = $type === 'ICS';
            $isReturned = $type === 'RRSP';
            $isReversal = $document->type === 'REV';
            $record = $line->propertyRecord;
            $originalIcs = $record->assignments->first(fn ($assignment) => $assignment->document?->type === 'ICS');

            return [
                'date' => $document->document_date?->format('Y-m-d'),
                'reference' => $document->document_number,
                'ics_number' => $isIssued ? $source->document_number : ($isReturned ? $originalIcs?->document?->document_number : ''),
                'rrsp_number' => $isReturned ? $source->document_number : '',
                'number' => $record->property_number,
                'description' => $record->item?->description ?: $record->item?->name,
                'issued' => $isIssued && ! $isReversal ? '1.000' : '',
                'returned' => $isReturned && ! $isReversal ? '1.000' : '',
                'status' => $isReversal ? 'Reversed' : ($isReturned ? 'Returned' : ($isIssued ? 'Issued' : '')),
                'office' => $record->assignments->firstWhere('document_id', $document->id)?->office?->name,
                'amount' => $isIssued && ! $isReversal ? PdfNumberFormatter::money((string) $record->acquisition_cost) : '',
            ];
        })->all();
        $subject = $all->first()?->document ?? new PropertyRecord;
        return $this->pdf->download('pdf.forms.regspi', ['rows' => $rows, 'pages' => PdfPagination::pages($rows, 20), 'watermark' => null], 'regspi.pdf', 'Annex A.4', $subject, $actor, $filters, 'A4', 'landscape');
    }
}
