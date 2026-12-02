@extends('pdf.layout', [
    'appendix' => '66',
    'title' => 'REPORT ON THE PHYSICAL COUNT OF INVENTORIES',
    'orientation' => 'landscape',
    'pageMargins' => '1.25in 0.86in 1in 0.5in',
])

@section('content')
    @foreach ($pages as $page)
        @include('pdf.partials.status-watermark', ['watermark' => $watermark])
        <div class="rpc-form">
        <p style="text-align: center">_________________________<br>(Type of Inventory Item)</p>
        <p style="text-align: center">As at {{ $countDate }}</p>
        <p><strong>Fund Cluster:</strong> {{ $document->fund_cluster }}</p>
        <p>
            For which __________________________ (Name of Accountable Officer),
            __________________________ (Official Designation),
            {{ $entityName }} (Entity Name) is accountable, having assumed such accountability on
            __________________________ (Date of Assumption).
        </p>
        <table class="rpc tight">
            <thead>
                <tr>
                    <th rowspan="2">Article</th><th rowspan="2">Description</th><th rowspan="2">Stock Number</th>
                    <th rowspan="2">Unit of Measure</th><th rowspan="2">Unit Value</th>
                    <th>Balance Per Card</th><th>On Hand Per Count</th>
                    <th colspan="2">Shortage/Overage</th><th rowspan="2">Remarks</th>
                </tr>
                <tr><th>(Quantity)</th><th>(Quantity)</th><th>Quantity</th><th>Value</th></tr>
            </thead>
            <tbody>
                @foreach ($page['rows'] as $line)
                    <tr style="height: 8pt">
                        <td>{{ $line['article'] ?? '' }}</td><td>{{ $line['description'] ?? '' }}</td>
                        <td>{{ $line['stock_number'] ?? '' }}</td><td>{{ $line['unit'] ?? '' }}</td>
                        <td>{{ $line['unit_value'] ?? '' }}</td><td>{{ $line['recorded'] ?? '' }}</td>
                        <td>{{ $line['counted'] ?? '' }}</td><td>{{ $line['variance'] ?? '' }}</td>
                        <td>{{ $line['variance_value'] ?? '' }}</td><td>{{ $line['remarks'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($page['is_last'])
            <table class="no-border" style="margin-top: 14pt">
                <tr>
                    <td style="width: 34%; vertical-align: top">
                        <strong>Certified Correct by:</strong>
                        @include('pdf.partials.signature-block', ['name' => $countedBy?->name, 'designation' => $countedBy?->position])
                        <div class="signature-caption">Signature over Printed Name of Inventory Committee Chair and Members</div>
                    </td>
                    <td style="width: 33%; vertical-align: top">
                        <strong>Approved by:</strong>
                        @include('pdf.partials.signature-block', ['name' => $approvedBy?->name, 'designation' => $approvedBy?->position])
                        <div class="signature-caption">Signature over Printed Name of Head of Agency/Entity or Authorized Representative</div>
                    </td>
                    <td style="width: 33%; vertical-align: top">
                        <strong>Verified by:</strong>
                        @include('pdf.partials.signature-block', ['name' => '', 'designation' => ''])
                        <div class="signature-caption">Signature over Printed Name of COA Representative</div>
                    </td>
                </tr>
            </table>
        @endif
        <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        </div>
        @if (! $loop->last)<div style="page-break-after: always"></div>@endif
    @endforeach
@endsection
