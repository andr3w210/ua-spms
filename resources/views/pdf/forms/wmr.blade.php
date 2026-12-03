@extends('pdf.layout', ['appendix' => '65', 'title' => 'WASTE MATERIALS REPORT', 'orientation' => 'landscape'])

@section('content')
    @foreach ($pages as $page)
        @include('pdf.partials.status-watermark', ['watermark' => $watermark])
        @include('pdf.partials.header-fields', ['rows' => [
            [['label' => 'Entity Name', 'value' => $document->entity_name], ['label' => 'Fund Cluster', 'value' => $document->fund_cluster]],
            [['label' => 'Place of Storage', 'value' => $document->office?->name], ['label' => 'Date', 'value' => $document->document_date?->format('Y-m-d')]],
        ]])
        <table class="tight"><thead><tr><th colspan="4">ITEMS FOR DISPOSAL</th><th colspan="3">RECORD OF SALES</th></tr><tr><th>Item</th><th>Quantity</th><th>Unit</th><th>Description</th><th>Official Receipt No.</th><th>Date</th><th>Amount</th></tr></thead>
            <tbody>@foreach ($page['rows'] as $line)<tr style="height:18pt"><td>{{ $line['item'] ?? '' }}</td><td>{{ $line['quantity'] ?? '' }}</td><td>{{ $line['unit'] ?? '' }}</td><td>{{ $line['description'] ?? '' }}</td><td>{{ $line['receipt_number'] ?? '' }}</td><td>{{ $line['receipt_date'] ?? '' }}</td><td>{{ $line['sale_amount'] ?? '' }}</td></tr>@endforeach</tbody>
        </table>
        @if ($page['is_last'])
            <table class="no-border" style="margin-top:9pt"><tr>
                <td style="width:50%"><strong>Certified Correct:</strong>@include('pdf.partials.signature-block', ['name' => $certifiedCorrect?->name, 'designation' => $certifiedCorrect?->position])<div class="signature-caption">Signature over Printed Name of Supply and/or Property Custodian</div></td>
                <td style="width:50%"><strong>Disposal Approved:</strong>@include('pdf.partials.signature-block', ['name' => $disposalApproved?->name, 'designation' => $disposalApproved?->position])<div class="signature-caption">Signature over Printed Name of Head of Agency/Entity or Authorized Representative</div></td>
            </tr></table>
            <p><strong>Certificate of Inspection:</strong> The form's disposal method checks, inspection officer signature and witness signature are blank because no corresponding data is stored.</p>
        @endif
        <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        @if (! $loop->last)<div style="page-break-after:always"></div>@endif
    @endforeach
@endsection
