@extends('pdf.layout', ['appendix' => 'RRPPE', 'title' => 'RECEIPT OF RETURNED PROPERTY, PLANT AND EQUIPMENT'])

@section('content')
    @foreach ($pages as $page)
        @include('pdf.partials.status-watermark', ['watermark' => $watermark])
        @include('pdf.partials.header-fields', ['rows' => [
            [['label' => 'Entity Name', 'value' => $document->entity_name], ['label' => 'Date', 'value' => $document->document_date?->format('Y-m-d')], ['label' => 'RRPPE No.', 'value' => $document->document_number], ['label' => 'Fund Cluster', 'value' => $document->fund_cluster]],
        ]])
        <table class="tight"><thead><tr><th>Property No.</th><th>Item Description</th><th>Quantity</th><th>Returned by</th><th>Received by</th><th>Remarks</th></tr></thead>
            <tbody>@foreach ($page['rows'] as $line)<tr style="height:18pt"><td>{{ $line['property_number'] ?? '' }}</td><td>{{ $line['description'] ?? '' }}</td><td>{{ $line['quantity'] ?? '' }}</td><td>{{ $line['from_name'] ?? '' }}</td><td>{{ $line['to_name'] ?? '' }}</td><td>{{ $line['remarks'] ?? '' }}</td></tr>@endforeach</tbody>
        </table>
        @if ($page['is_last'])
            <table class="no-border" style="margin-top:24pt"><tr>
                <td style="width:50%"><strong>Returned by:</strong>@include('pdf.partials.signature-block', ['name' => $issuedBy?->name, 'designation' => $issuedBy?->position])</td>
                <td style="width:50%"><strong>Received by:</strong>@include('pdf.partials.signature-block', ['name' => $receivedBy?->name, 'designation' => $receivedBy?->position])</td>
            </tr></table>
        @endif
        <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        @if (! $loop->last)<div style="page-break-after:always"></div>@endif
    @endforeach
@endsection
