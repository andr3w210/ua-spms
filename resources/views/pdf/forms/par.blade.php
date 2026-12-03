@extends('pdf.layout', ['appendix' => '71', 'title' => 'PROPERTY ACKNOWLEDGMENT RECEIPT', 'orientation' => 'landscape'])

@section('content')
    @foreach ($pages as $page)
        @include('pdf.partials.status-watermark', ['watermark' => $watermark])
        @include('pdf.partials.header-fields', ['rows' => [
            [['label' => 'Entity Name', 'value' => $document->entity_name], ['label' => 'Fund Cluster', 'value' => $document->fund_cluster], ['label' => 'PAR No.', 'value' => $document->document_number]],
        ]])
        <table class="tight"><thead><tr><th>Quantity</th><th>Unit</th><th>Description</th><th>Property Number</th><th>Date Acquired</th><th>Amount</th></tr></thead>
            <tbody>@foreach ($page['rows'] as $line)<tr style="height:18pt"><td>{{ $line['quantity'] ?? '' }}</td><td>{{ $line['unit'] ?? '' }}</td><td>{{ $line['description'] ?? '' }}</td><td>{{ $line['property_number'] ?? '' }}</td><td>{{ $line['acquisition_date'] ?? '' }}</td><td>{{ $line['amount'] ?? '' }}</td></tr>@endforeach</tbody>
        </table>
        @if ($page['is_last'])
            <table class="no-border" style="margin-top:24pt"><tr>
                <td style="width:50%"><strong>Received by:</strong>@include('pdf.partials.signature-block', ['name' => $receivedBy?->name, 'designation' => $receivedBy?->position, 'office' => $receivedBy?->employee?->office?->name, 'signedAt' => $receivedBy?->signed_at])<div class="signature-caption">End User / Position, Office / Date</div></td>
                <td style="width:50%"><strong>Issued by:</strong>@include('pdf.partials.signature-block', ['name' => $issuedBy?->name, 'designation' => $issuedBy?->position, 'office' => $issuedBy?->employee?->office?->name, 'signedAt' => $issuedBy?->signed_at])<div class="signature-caption">Supply and/or Property Custodian / Position, Office / Date</div></td>
            </tr></table>
        @endif
        <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        @if (! $loop->last)<div style="page-break-after:always"></div>@endif
    @endforeach
@endsection
