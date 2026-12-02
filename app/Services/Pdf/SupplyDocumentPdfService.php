<?php

namespace App\Services\Pdf;

use App\Models\Iar;
use App\Models\Ris;
use App\Models\Setting;
use App\Models\User;
use App\Support\Pdf\PdfFormStatus;
use App\Support\Pdf\PdfNumberFormatter;
use App\Support\Pdf\PdfPagination;
use Illuminate\Http\Response;

class SupplyDocumentPdfService
{
    public function __construct(private FormPdfService $pdf) {}

    public function iar(Iar $iar, User $actor): Response
    {
        $iar->load([
            'document.office', 'document.reversals', 'document.signatories',
            'purchaseOrder.supplier', 'items.item.unit', 'items.purchaseOrderItem',
        ]);
        $document = $iar->document;
        $complete = $iar->items->isNotEmpty() && $iar->items->every(function ($line): bool {
            $poLine = $line->purchaseOrderItem;
            if ($poLine === null) {
                return false;
            }

            $receivedBefore = $line->received_before ?? $poLine->quantity_received;

            return bccomp(
                bcadd((string) $receivedBefore, (string) $line->quantity, 3),
                (string) $poLine->quantity,
                3,
            ) >= 0;
        });

        $partialQuantities = $iar->items->map(fn ($line): string => ($line->item->stock_number ?? '').' '.
            PdfNumberFormatter::quantity((string) $line->quantity).' '.($line->item->unit?->name ?? ''))
            ->implode('; ');
        $entityName = Setting::where('key', 'entity_name')->value('value');

        $data = [
            'document' => $document,
            'entityName' => is_string($entityName) ? $entityName : '',
            'pages' => PdfPagination::pages($iar->items->map(fn ($line): array => [
                'stock_number' => $line->item->stock_number,
                'description' => $line->item->description ?: $line->item->name,
                'unit' => $line->item->unit?->name,
                'quantity' => PdfNumberFormatter::quantity((string) $line->quantity),
            ])->all(), 13),
            'supplier' => $iar->supplier?->name ?? $iar->purchaseOrder?->supplier?->name,
            'purchaseOrderNumber' => $iar->purchaseOrder?->po_number ?? $iar->purchase_order_number,
            'purchaseOrderDate' => $iar->purchaseOrder?->po_date?->format('Y-m-d') ?? $iar->purchase_order_date?->format('Y-m-d'),
            'invoiceNumber' => $iar->invoice_number,
            'invoiceDate' => $iar->invoice_date?->format('Y-m-d'),
            'complete' => $complete,
            'partialQuantities' => $complete ? '' : $partialQuantities,
            'inspector' => $document->signatories->firstWhere('role', 'inspector'),
            'receiver' => $document->signatories->firstWhere('role', 'receiver'),
            'watermark' => PdfFormStatus::watermark($document->status, $document->reversals->isNotEmpty()),
        ];

        return $this->pdf->download(
            'pdf.forms.iar', $data, $document->document_number.'.pdf', 'Appendix 62',
            $document, $actor, [],
        );
    }

    public function ris(Ris $ris, User $actor): Response
    {
        $ris->load([
            'document.office', 'document.reversals', 'document.signatories',
            'items.item.unit',
        ]);
        $document = $ris->document;
        $entityName = Setting::where('key', 'entity_name')->value('value');

        $data = [
            'document' => $document,
            'entityName' => is_string($entityName) ? $entityName : '',
            'pages' => PdfPagination::pages($ris->items->map(function ($line) use ($document): array {
                $issued = (string) $line->quantity_issued;
                $posted = $document->status === 'posted';
                $shortfall = $posted
                    ? bcsub((string) $line->quantity_requested, $issued, 3)
                    : '0.000';

                return [
                    'stock_number' => $line->item->stock_number,
                    'unit' => $line->item->unit?->name,
                    'description' => $line->item->description ?: $line->item->name,
                    'requested' => PdfNumberFormatter::quantity((string) $line->quantity_requested),
                    'issued' => $posted ? PdfNumberFormatter::quantity($issued) : '',
                    'remarks' => $posted && bccomp($shortfall, '0', 3) > 0
                        ? 'Shortfall: '.PdfNumberFormatter::quantity($shortfall)
                        : '',
                ];
            })->all(), 20),
            'purpose' => $ris->purpose,
            'signatories' => [
                'requested_by' => $document->signatories->firstWhere('role', 'requested_by'),
                'approved_by' => $document->signatories->firstWhere('role', 'approved_by'),
                'issued_by' => $document->signatories->firstWhere('role', 'issued_by'),
                'received_by' => $document->signatories->firstWhere('role', 'received_by'),
            ],
            'watermark' => PdfFormStatus::watermark($document->status, $document->reversals->isNotEmpty()),
        ];

        return $this->pdf->download(
            'pdf.forms.ris', $data, $document->document_number.'.pdf', 'Appendix 63',
            $document, $actor, [],
        );
    }
}
