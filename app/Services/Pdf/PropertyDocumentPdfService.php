<?php

namespace App\Services\Pdf;

use App\Models\Document;
use App\Models\PropertyRecord;
use App\Models\User;
use App\Support\Pdf\PdfFormStatus;
use App\Support\Pdf\PdfNumberFormatter;
use App\Support\Pdf\PdfPagination;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PropertyDocumentPdfService
{
    public function __construct(private FormPdfService $pdf) {}

    public function semiExpendable(Document $document, User $actor): Response
    {
        $source = $this->sourceDocument($document, ['ICS', 'RRSP']);
        $type = $source->type;
        $source->load($this->relations());
        Gate::forUser($actor)->authorize('view', $source);

        return $this->renderDocument($document, $source, $actor, match ($type) {
            'ICS' => ['Appendix 59', 'INVENTORY CUSTODIAN SLIP', 'pdf.forms.ics'],
            default => ['Annex A.6', 'RECEIPT OF RETURNED SEMI-EXPENDABLE PROPERTY', 'pdf.forms.rrsp'],
        });
    }

    public function ppe(Document $document, User $actor): Response
    {
        $source = $this->sourceDocument($document, ['PAR', 'RRPPE', 'PTR']);
        $source->load($this->relations());
        Gate::forUser($actor)->authorize('view', $source);
        $template = match ($source->type) {
            'PAR' => ['Appendix 71', 'PROPERTY ACKNOWLEDGMENT RECEIPT', 'pdf.forms.par'],
            'PTR' => ['Appendix 76', 'PROPERTY TRANSFER REPORT', 'pdf.forms.ptr'],
            default => ['RRPPE', 'RECEIPT OF RETURNED PROPERTY, PLANT AND EQUIPMENT', 'pdf.forms.rrppe'],
        };

        return $this->renderDocument($document, $source, $actor, $template);
    }

    private function renderDocument(Document $requested, Document $source, User $actor, array $template): Response
    {
        $isReversed = $requested->type === 'REV' || $source->reversals->isNotEmpty();
        $receiving = $source->signatories->firstWhere('role', 'received_by');
        $issuing = $source->signatories->firstWhere('role', 'issued_by');
        $rows = $source->propertyDocumentItems->map(function ($line) use ($source): array {
            $record = $line->propertyRecord;
            $assignments = $record->assignments->sortBy('id')->values();
            $current = $assignments->first(fn ($assignment) => (int) $assignment->document_id === (int) $source->id);
            $prior = $current
                ? $assignments->filter(fn ($assignment) => $assignment->id < $current->id)->last()
                : null;
            $originalIcs = $assignments->first(fn ($assignment) => $assignment->document?->type === 'ICS');
            $transfer = $source->propertyTransfers->firstWhere('property_record_id', $record->id);
            $cost = (string) $record->acquisition_cost;

            return [
                'quantity' => '',
                'unit' => $record->item?->unit?->abbreviation ?? $record->item?->unit?->name,
                'unit_cost' => PdfNumberFormatter::money($cost),
                'total_cost' => PdfNumberFormatter::money($cost),
                'amount' => PdfNumberFormatter::money($cost),
                'description' => $record->item?->description ?: $record->item?->name,
                'property_number' => $record->property_number,
                'inventory_item_number' => $record->property_number,
                'useful_life' => $record->item?->category?->useful_life_months,
                'acquisition_date' => $record->acquisition_date?->format('Y-m-d'),
                'from_name' => $prior?->employee?->name,
                'from_office' => $prior?->office?->name,
                'to_name' => $current?->employee?->name,
                'to_office' => $current?->office?->name,
                'ics_number' => $originalIcs?->document?->document_number,
                'condition' => '',
                'reason' => $transfer?->reason,
            ];
        })->all();

        $data = [
            'document' => $source,
            'requestedDocument' => $requested,
            'pages' => PdfPagination::pages($rows, 12),
            'watermark' => PdfFormStatus::watermark($source->status, $isReversed),
            'issuedBy' => $issuing,
            'receivedBy' => $receiving,
            'returnedBy' => $rows[0]['from_name'] ?? '',
            'fromName' => $rows[0]['from_name'] ?? '',
            'fromOffice' => $rows[0]['from_office'] ?? '',
            'toName' => $rows[0]['to_name'] ?? '',
            'toOffice' => $rows[0]['to_office'] ?? '',
            'reason' => $rows[0]['reason'] ?? '',
        ];

        return $this->pdf->download(
            $template[2], $data, $source->document_number.'.pdf', $template[0], $source, $actor,
            $requested->id === $source->id ? [] : ['reversal_document_id' => $requested->id],
        );
    }

    private function sourceDocument(Document $document, array $types): Document
    {
        if ($document->type === 'REV') {
            $document->loadMissing('reversedDocument');
            abort_unless(in_array($document->reversedDocument?->type, $types, true), 404);

            return $document->reversedDocument;
        }

        abort_unless(in_array($document->type, $types, true), 404);

        return $document;
    }

    private function relations(): array
    {
        return [
            'fund', 'office', 'signatories.employee.office', 'reversals', 'propertyTransfers',
            'propertyDocumentItems.propertyRecord.item.unit',
            'propertyDocumentItems.propertyRecord.item.category',
            'propertyDocumentItems.propertyRecord.assignments.employee.office',
            'propertyDocumentItems.propertyRecord.assignments.office',
            'propertyDocumentItems.propertyRecord.assignments.document',
        ];
    }
}
