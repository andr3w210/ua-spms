@extends('pdf.layout', ['appendix' => '59', 'title' => 'INVENTORY CUSTODIAN SLIP', 'orientation' => 'landscape'])

@section('content')
    @foreach ($pages as $page)
        @include('pdf.partials.status-watermark', ['watermark' => $watermark])
        @include('pdf.partials.header-fields', ['rows' => [
            [['label' => 'Entity Name', 'value' => $document->entity_name], ['label' => 'Fund Cluster', 'value' => $document->fund_cluster], ['label' => 'ICS No.', 'value' => $document->document_number]],
        ]])
        <table class="tight"><thead><tr><th>Quantity</th><th>Unit</th><th>Unit Cost</th><th>Total Cost</th><th>Description</th><th>Inventory Item No.</th><th>Estimated Useful Life</th></tr></thead>
            <tbody>@foreach ($page['rows'] as $line)<tr style="height:18pt"><td>{{ $line['quantity'] ?? '' }}</td><td>{{ $line['unit'] ?? '' }}</td><td>{{ $line['unit_cost'] ?? '' }}</td><td>{{ $line['total_cost'] ?? '' }}</td><td>{{ $line['description'] ?? '' }}</td><td>{{ $line['inventory_item_number'] ?? '' }}</td><td>{{ $line['useful_life'] ?? '' }}</td></tr>@endforeach</tbody>
        </table>
        @if ($page['is_last'])
            <table class="no-border" style="margin-top:24pt"><tr>
                <td style="width:50%"><strong>Received from:</strong>@include('pdf.partials.signature-block', ['name' => $issuedBy?->name, 'designation' => $issuedBy?->position, 'office' => $issuedBy?->employee?->office?->name, 'signedAt' => $issuedBy?->signed_at])<div class="signature-caption">Signature Over Printed Name / Position / Office / Date</div></td>
                <td style="width:50%"><strong>Received by:</strong>@include('pdf.partials.signature-block', ['name' => $receivedBy?->name, 'designation' => $receivedBy?->position, 'office' => $receivedBy?->employee?->office?->name, 'signedAt' => $receivedBy?->signed_at])<div class="signature-caption">Signature Over Printed Name / Position / Office / Date</div></td>
            </tr></table>
        @endif
        <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        @if (! $loop->last)<div style="page-break-after:always"></div>@endif
    @endforeach
@endsection
