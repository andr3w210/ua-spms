@extends('pdf.layout', ['appendix' => 'Annex A.6', 'title' => 'RECEIPT OF RETURNED SEMI-EXPENDABLE PROPERTY'])

@section('content')
    @foreach ($pages as $page)
        @include('pdf.partials.status-watermark', ['watermark' => $watermark])
        @include('pdf.partials.header-fields', ['rows' => [
            [['label' => 'Entity Name', 'value' => $document->entity_name], ['label' => 'Date', 'value' => $document->document_date?->format('Y-m-d')], ['label' => 'RRSP No.', 'value' => $document->document_number], ['label' => 'Fund Cluster', 'value' => $document->fund_cluster]],
        ]])
        <p>This acknowledges receipt of the returned semi-expendable property.</p>
        <table class="tight"><thead><tr><th>Item Description</th><th>Quantity</th><th>ICS No.</th><th>End User</th><th>Remarks</th></tr></thead>
            <tbody>@foreach ($page['rows'] as $line)<tr style="height:18pt"><td>{{ $line['description'] ?? '' }}</td><td>{{ $line['quantity'] ?? '' }}</td><td>{{ $line['ics_number'] ?? '' }}</td><td>{{ $line['from_name'] ?? '' }}</td><td>{{ $line['remarks'] ?? '' }}</td></tr>@endforeach</tbody>
        </table>
        @if ($page['is_last'])
            <table class="no-border" style="margin-top:24pt"><tr>
                <td style="width:50%"><strong>Returned by:</strong>@include('pdf.partials.signature-block', ['name' => $returnedBy, 'designation' => ''])<div class="signature-caption">End User / Date</div></td>
                <td style="width:50%"><strong>Received by:</strong>@include('pdf.partials.signature-block', ['name' => $receivedBy?->name, 'designation' => $receivedBy?->position])<div class="signature-caption">Head, Property and/or Supply Division/Unit / Date</div></td>
            </tr></table>
        @endif
        <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        @if (! $loop->last)<div style="page-break-after:always"></div>@endif
    @endforeach
@endsection
