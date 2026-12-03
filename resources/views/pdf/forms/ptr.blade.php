@extends('pdf.layout', ['appendix' => '76', 'title' => 'PROPERTY TRANSFER REPORT', 'orientation' => 'landscape'])

@section('content')
    @foreach ($pages as $page)
        @include('pdf.partials.status-watermark', ['watermark' => $watermark])
        @include('pdf.partials.header-fields', ['rows' => [
            [['label' => 'Entity Name', 'value' => $document->entity_name], ['label' => 'Fund Cluster', 'value' => $document->fund_cluster], ['label' => 'PTR No.', 'value' => $document->document_number], ['label' => 'Date', 'value' => $document->document_date?->format('Y-m-d')]],
            [['label' => 'From Accountable Officer/Agency/Fund Cluster', 'value' => $fromName.' / '.$fromOffice.' / '.$document->fund_cluster], ['label' => 'To Accountable Officer/Agency/Fund Cluster', 'value' => $toName.' / '.$toOffice.' / '.$document->fund_cluster]],
        ]])
        <p><strong>Transfer Type:</strong> Donation [ ] &nbsp; Relocate [ ] &nbsp; Reassignment [ ] &nbsp; Others [ ]</p>
        <table class="tight"><thead><tr><th>Date Acquired</th><th>Property No.</th><th>Description</th><th>Amount</th><th>Condition of PPE</th></tr></thead>
            <tbody>@foreach ($page['rows'] as $line)<tr style="height:18pt"><td>{{ $line['acquisition_date'] ?? '' }}</td><td>{{ $line['property_number'] ?? '' }}</td><td>{{ $line['description'] ?? '' }}</td><td>{{ $line['amount'] ?? '' }}</td><td>{{ $line['condition'] ?? '' }}</td></tr>@endforeach</tbody>
        </table>
        @if ($page['is_last'])
            <p><strong>Reason for Transfer:</strong> {{ $reason }}</p>
            <table class="no-border" style="margin-top:18pt"><tr>
                <td><strong>Approved by:</strong>@include('pdf.partials.signature-block', ['name' => '', 'designation' => ''])</td>
                <td><strong>Released/Issued by:</strong>@include('pdf.partials.signature-block', ['name' => $issuedBy?->name, 'designation' => $issuedBy?->position, 'office' => $issuedBy?->employee?->office?->name, 'signedAt' => $issuedBy?->signed_at])</td>
                <td><strong>Received by:</strong>@include('pdf.partials.signature-block', ['name' => $receivedBy?->name, 'designation' => $receivedBy?->position, 'office' => $receivedBy?->employee?->office?->name, 'signedAt' => $receivedBy?->signed_at])</td>
            </tr></table>
        @endif
        <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        @if (! $loop->last)<div style="page-break-after:always"></div>@endif
    @endforeach
@endsection
