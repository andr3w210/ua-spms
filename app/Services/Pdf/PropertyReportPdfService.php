<?php

namespace App\Services\Pdf;

use App\Models\PhysicalCount;
use App\Models\PropertyRecord;
use App\Models\User;
use App\Services\PropertyRegistryQueryService;
use App\Services\PropertyReportDataService;
use App\Support\Pdf\PdfFormStatus;
use App\Support\Pdf\PdfNumberFormatter;
use App\Support\Pdf\PdfOfficeFilter;
use App\Support\Pdf\PdfPagination;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PropertyReportPdfService
{
    public function __construct(
        private FormPdfService $pdf,
        private PropertyRegistryQueryService $registries,
        private PropertyReportDataService $data,
    ) {}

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
        $report = $this->data->ppeLedger($record);
        $document = $report['status_document'];
        $rows = $report['rows']->map(fn ($row) => [
            ...$row,
            'period_depreciation' => PdfNumberFormatter::money($row['period_depreciation']),
            'accumulated_depreciation' => PdfNumberFormatter::money($row['accumulated_depreciation']),
            'residual_value' => $row['residual_value'] === '' ? '' : PdfNumberFormatter::money($row['residual_value']),
            'carrying_amount' => PdfNumberFormatter::money($row['carrying_amount']),
        ])->all();
        return $this->pdf->download('pdf.forms.ppelc', ['record' => $record, 'headerDocument' => $report['header_document'], 'pages' => PdfPagination::pages($rows, 20), 'watermark' => $document ? PdfFormStatus::watermark($document->status, $document->reversals()->exists()) : null], 'ppelc-'.$record->property_number.'.pdf', 'PPELC', $record, $actor);
    }

    public function count(PhysicalCount $count, User $actor): Response
    {
        $count->load(['document.office', 'document.fund', 'document.signatories', 'document.reversals', 'propertyItems.propertyRecord.item.unit', 'propertyItems.assignment.employee', 'propertyItems.assignment.office']);
        Gate::forUser($actor)->authorize('viewAny', PropertyRecord::class);
        $ppe = $count->document->type === 'RPCPPE';
        abort_unless($ppe || $count->document->type === 'RPCSP', 404);
        $rows = $this->data->physicalPropertyCount($count)->map(fn ($row) => [
            ...$row, 'value' => PdfNumberFormatter::money($row['value']),
        ])->all();
        return $this->pdf->download('pdf.forms.rpc-property', ['document' => $count->document, 'count' => $count, 'rows' => $rows, 'pages' => PdfPagination::pages($rows, 18), 'watermark' => PdfFormStatus::watermark($count->document->status, $count->document->reversals->isNotEmpty())], $count->document->document_number.'.pdf', $ppe ? 'Appendix 73' : 'Annex A.8', $count->document, $actor);
    }

    public function regspi(array $filters, User $actor): Response
    {
        Gate::forUser($actor)->authorize('viewAny', PropertyRecord::class);
        $filters = PdfOfficeFilter::restrict($filters, $actor);
        $rows = $this->registries->regspiRows($filters)->all();
        $recordIds = PropertyRecord::query()->whereIn('property_number', collect($rows)->pluck('number'))->pluck('id');
        $subject = PropertyRecord::find($recordIds->first()) ?? new PropertyRecord;
        return $this->pdf->download('pdf.forms.regspi', ['rows' => $rows, 'pages' => PdfPagination::pages($rows, 20), 'watermark' => null], 'regspi.pdf', 'Annex A.4', $subject, $actor, $filters, 'A4', 'landscape');
    }
}
