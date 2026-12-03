<?php

namespace App\Services\Pdf;

use App\Models\Disposal;
use App\Models\Document;
use App\Models\LossReport;
use App\Models\User;
use App\Support\Pdf\PdfFormStatus;
use App\Support\Pdf\PdfNumberFormatter;
use App\Support\Pdf\PdfPagination;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class DisposalDocumentPdfService
{
    public function __construct(private FormPdfService $pdf) {}

    public function loss(LossReport $report, User $actor): Response
    {
        $report->load([
            'document.office', 'document.signatories', 'document.reversals',
            'propertyRecord.item', 'assignment.employee.office', 'assignment.document',
        ]);
        $document = $report->document;
        Gate::forUser($actor)->authorize('view', $document);
        $record = $report->propertyRecord;
        $approver = $document->signatories->firstWhere('role', 'approved_by');
        $parAssignment = $record->assignments->first(fn ($assignment) => $assignment->document?->type === 'PAR');
        $rows = [[
            'property_number' => $record->property_number,
            'description' => $record->item?->description ?: $record->item?->name,
            'acquisition_cost' => PdfNumberFormatter::money((string) $record->acquisition_cost),
        ]];

        return $this->pdf->download('pdf.forms.rlsddp', [
            'document' => $document,
            'report' => $report,
            'rows' => $rows,
            'accountableOfficer' => $report->assignment->employee,
            'notedBy' => $approver,
            'parDocument' => $parAssignment?->document,
            'watermark' => PdfFormStatus::watermark($document->status, $document->reversals->isNotEmpty()),
        ], $document->document_number.'.pdf', 'Appendix 75', $document, $actor);
    }

    public function iirup(Disposal $disposal, User $actor): Response
    {
        $disposal->load([
            'document.office', 'document.signatories', 'document.reversals',
            'items.propertyRecord.item', 'items.propertyRecord.depreciationEntries.document',
            'items.propertyRecord.depreciationEntries.reversal.document',
            'items.propertyRecord.assignments.employee', 'inspections.employee',
        ]);
        $document = $disposal->document;
        Gate::forUser($actor)->authorize('view', $document);
        $rows = $disposal->items->map(function ($line) use ($document, $disposal): array {
            $record = $line->propertyRecord;
            $depreciation = null;
            foreach ($record->depreciationEntries as $entry) {
                if ($entry->document->status !== 'posted'
                    || $entry->document->document_date->gt($document->document_date)) {
                    continue;
                }
                $depreciation = $depreciation === null ? (string) $entry->amount : bcadd($depreciation, (string) $entry->amount, 2);
                if ($entry->reversal && $entry->reversal->document->status === 'posted'
                    && $entry->reversal->document->document_date->lte($document->document_date)) {
                    $depreciation = bcadd($depreciation ?? '0.00', (string) $entry->reversal->amount, 2);
                }
            }
            $amount = $line->carrying_amount === null ? null : (string) $line->carrying_amount;
            $mode = match ($disposal->mode) {
                'sale' => 'sale',
                'transfer_without_cost' => 'transfer',
                'destruction' => 'destruction',
                default => 'other',
            };

            return [
                'date_acquired' => $record->acquisition_date?->format('Y-m-d'),
                'particulars' => $record->item?->description ?: $record->item?->name,
                'property_number' => $record->property_number,
                'quantity' => '',
                'unit_cost' => PdfNumberFormatter::money((string) $record->acquisition_cost),
                'total_cost' => PdfNumberFormatter::money((string) $record->acquisition_cost),
                'accumulated_depreciation' => $depreciation === null ? '' : PdfNumberFormatter::money($depreciation),
                'accumulated_impairment' => '',
                'carrying_amount' => $amount === null ? '' : PdfNumberFormatter::money($amount),
                'remarks' => trim($line->condition.' '.$line->remarks),
                'sale' => $mode === 'sale' ? 'X' : '',
                'transfer' => $mode === 'transfer' ? 'X' : '',
                'destruction' => $mode === 'destruction' ? 'X' : '',
                'other' => $mode === 'other' ? $disposal->mode_details : '',
                'disposal_total' => '',
                'appraised_value' => $line->appraised_value === null ? '' : PdfNumberFormatter::money((string) $line->appraised_value),
            ];
        })->all();
        $prepared = $document->signatories->firstWhere('role', 'prepared_by');
        $inspector = $disposal->inspections->first()?->employee;

        return $this->pdf->download('pdf.forms.iirup', [
            'document' => $document,
            'disposal' => $disposal,
            'pages' => PdfPagination::pages($rows, 10),
            'preparedBy' => $prepared,
            'accountableOfficer' => $disposal->items->first()?->propertyRecord->assignments->firstWhere('id', $disposal->items->first()?->property_assignment_id)?->employee,
            'reviewedBy' => $document->signatories->firstWhere('role', 'reviewed_by'),
            'approvedBy' => $document->signatories->firstWhere('role', 'approved_by'),
            'inspectionOfficer' => $inspector,
            'witness' => null,
            'findings' => $disposal->inspections->pluck('findings')->unique()->implode('; '),
            'watermark' => PdfFormStatus::watermark($document->status, $document->reversals->isNotEmpty()),
        ], $document->document_number.'.pdf', 'Appendix 74', $document, $actor);
    }

    public function waste(Document $document, User $actor): Response
    {
        abort_unless($document->type === 'WMR', 404);
        $document->load(['office', 'signatories', 'reversals', 'wasteItems.item.unit']);
        Gate::forUser($actor)->authorize('view', $document);
        $rows = $document->wasteItems->map(fn ($line): array => [
            'item' => $line->item?->name,
            'quantity' => PdfNumberFormatter::quantity((string) $line->quantity),
            'unit' => $line->item?->unit?->abbreviation ?? $line->item?->unit?->name,
            'description' => trim(($line->item?->description ?? '').($line->reason !== '' ? ' Reason: '.$line->reason : '')),
            'receipt_number' => '',
            'receipt_date' => '',
            'sale_amount' => '',
        ])->all();

        return $this->pdf->download('pdf.forms.wmr', [
            'document' => $document,
            'pages' => PdfPagination::pages($rows, 10),
            'certifiedCorrect' => $document->signatories->firstWhere('role', 'prepared_by'),
            'disposalApproved' => $document->signatories->firstWhere('role', 'approved_by'),
            'watermark' => PdfFormStatus::watermark($document->status, $document->reversals->isNotEmpty()),
        ], $document->document_number.'.pdf', 'Appendix 65', $document, $actor);
    }
}
