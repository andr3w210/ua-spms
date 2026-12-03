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
        $record->load(['item.unit', 'fund', 'iarItem.iar.document', 'assignments.office', 'assignments.document']);
        $rows = $record->assignments->map(fn ($a) => ['date' => $a->assigned_at?->format('Y-m-d'), 'reference' => $a->document?->document_number, 'receipt' => '', 'issue' => '', 'office' => $a->office?->name, 'balance' => '', 'amount' => PdfNumberFormatter::money((string) $record->acquisition_cost), 'remarks' => $a->custody_state])->all();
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
        $rows = $record->depreciationEntries->map(fn ($entry) => ['date' => $entry->document->document_date?->format('Y-m-d'), 'reference' => $entry->document->document_number, 'depreciation' => PdfNumberFormatter::money((string) $entry->amount), 'reversal' => $entry->reversal?->document?->document_number, 'remarks' => $entry->reversal?->amount ? PdfNumberFormatter::money((string) $entry->reversal->amount) : ''])->all();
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
        Gate::forUser($actor)->authorize('viewAny', \App\Models\Iar::class);
        $filters = PdfOfficeFilter::restrict($filters, $actor);
        $query = PropertyDocumentItem::whereHas('propertyRecord', fn ($q) => $q->whereIn('classification', ['semi_expendable_low', 'semi_expendable_high']))->whereHas('document', function ($q) use ($filters): void {
            $q->where('status', 'posted')->where(fn ($q) => $q->whereIn('type', ['ICS', 'RRSP'])->orWhereHas('reversedDocument', fn ($q) => $q->whereIn('type', ['ICS', 'RRSP'])));
            foreach (['fund_id', 'office_id'] as $field) if (! empty($filters[$field])) $q->where($field, $filters[$field]);
            if (! empty($filters['from'])) $q->whereDate('document_date', '>=', $filters['from']);
            if (! empty($filters['to'])) $q->whereDate('document_date', '<=', $filters['to']);
        });
        $all = $query->with(['document.reversedDocument', 'propertyRecord.item.unit', 'propertyRecord.assignments.office'])->latest('id')->get();
        $rows = $all->map(fn ($line) => ['date' => $line->document->document_date?->format('Y-m-d'), 'reference' => $line->document->document_number, 'number' => $line->propertyRecord->property_number, 'description' => $line->propertyRecord->item?->description ?: $line->propertyRecord->item?->name, 'issued' => '1', 'office' => $line->propertyRecord->assignments->last()?->office?->name, 'amount' => PdfNumberFormatter::money((string) $line->propertyRecord->acquisition_cost)])->all();
        $subject = $all->first()?->document ?? new PropertyRecord;
        return $this->pdf->download('pdf.forms.regspi', ['rows' => $rows, 'pages' => PdfPagination::pages($rows, 20), 'watermark' => null], 'regspi.pdf', 'Annex A.4', $subject, $actor, $filters, 'A4', 'landscape');
    }
}
