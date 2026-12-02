@extends('pdf.layout', ['appendix' => '62', 'title' => 'INSPECTION AND ACCEPTANCE REPORT'])

@section('content')
    @foreach ($pages as $page)
        @include('pdf.partials.status-watermark', ['watermark' => $watermark])
        @include('pdf.partials.header-fields', ['rows' => [
            [
                ['label' => 'Entity Name', 'value' => $entityName],
                ['label' => 'Fund Cluster', 'value' => $document->fund_cluster],
            ],
            [
                ['label' => 'Supplier', 'value' => $supplier],
                ['label' => 'IAR No.', 'value' => $document->document_number],
            ],
            [
                ['label' => 'PO No./Date', 'value' => trim(($purchaseOrderNumber ?? '').' '.($purchaseOrderDate ?? ''))],
                ['label' => 'Date', 'value' => $document->document_date?->format('Y-m-d')],
            ],
            [
                ['label' => 'Requisitioning Office/Dept.', 'value' => $document->office?->name],
                ['label' => 'Invoice No.', 'value' => $invoiceNumber],
            ],
            [
                ['label' => 'Responsibility Center Code', 'value' => $document->responsibility_center_code],
                ['label' => 'Invoice Date', 'value' => $invoiceDate],
            ],
        ]])
        <table class="tight">
            <thead><tr><th>Stock/Property No.</th><th>Description</th><th>Unit</th><th>Quantity</th></tr></thead>
            <tbody>
                @foreach ($page['rows'] as $line)
                    <tr style="height: 18pt">
                        <td>{{ $line['stock_number'] ?? '' }}</td>
                        <td>{{ $line['description'] ?? '' }}</td>
                        <td>{{ $line['unit'] ?? '' }}</td>
                        <td>{{ $line['quantity'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($page['is_last'])
            <table class="no-border" style="margin-top: 12pt">
                <tr>
                    <td style="width: 50%; vertical-align: top">
                        <strong>INSPECTION</strong>
                        <p>Date Inspected: {{ $inspector?->signed_at?->format('Y-m-d') }}</p>
                        <p>{{ in_array($document->status, ['accepted', 'posted'], true) ? '☒' : '☐' }} Inspected, verified and found in order as to quantity and specifications</p>
                        @include('pdf.partials.signature-block', ['name' => $inspector?->name, 'designation' => $inspector?->position])
                        <div class="signature-caption">Inspection Officer/Inspection Committee</div>
                    </td>
                    <td style="width: 50%; vertical-align: top">
                        <strong>ACCEPTANCE</strong>
                        <p>Date Received: {{ $receiver?->signed_at?->format('Y-m-d') }}</p>
                        <p>{{ $complete ? '☒' : '☐' }} Complete</p>
                        <p>{{ ! $complete ? '☒' : '☐' }} Partial (pls. specify quantity): {{ $partialQuantities }}</p>
                        @include('pdf.partials.signature-block', ['name' => $receiver?->name, 'designation' => $receiver?->position])
                        <div class="signature-caption">Supply and/or Property Custodian</div>
                    </td>
                </tr>
            </table>
        @endif
        <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        @if (! $loop->last)<div style="page-break-after: always"></div>@endif
    @endforeach
@endsection
