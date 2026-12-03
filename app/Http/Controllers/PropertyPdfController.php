<?php

namespace App\Http\Controllers;

use App\Models\Disposal;
use App\Models\Document;
use App\Models\LossReport;
use App\Models\PhysicalCount;
use App\Models\PropertyRecord;
use App\Services\Pdf\DisposalDocumentPdfService;
use App\Services\Pdf\PropertyDocumentPdfService;
use App\Services\Pdf\PropertyReportPdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PropertyPdfController extends Controller
{
    public function custody(Document $document, PropertyDocumentPdfService $service): Response
    {
        return $service->semiExpendable($document, request()->user());
    }

    public function ppeDocument(Document $document, PropertyDocumentPdfService $service): Response
    {
        return $service->ppe($document, request()->user());
    }

    public function loss(LossReport $lossReport, DisposalDocumentPdfService $service): Response
    {
        return $service->loss($lossReport, request()->user());
    }

    public function iirup(Disposal $disposal, DisposalDocumentPdfService $service): Response
    {
        return $service->iirup($disposal, request()->user());
    }

    public function wmr(Document $document, DisposalDocumentPdfService $service): Response
    {
        return $service->waste($document, request()->user());
    }

    public function card(PropertyRecord $propertyRecord, PropertyReportPdfService $service): Response
    {
        return $service->card($propertyRecord, request()->user());
    }

    public function ppelc(PropertyRecord $propertyRecord, PropertyReportPdfService $service): Response
    {
        return $service->ppeLedger($propertyRecord, request()->user());
    }

    public function count(PhysicalCount $physicalCount, PropertyReportPdfService $service): Response
    {
        return $service->count($physicalCount, request()->user());
    }

    public function regspi(Request $request, PropertyReportPdfService $service): Response
    {
        $filters = $request->validate([
            'fund_id' => ['nullable', 'integer', 'exists:funds,id'],
            'office_id' => ['nullable', 'integer', 'exists:offices,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return $service->regspi($filters, $request->user());
    }
}
