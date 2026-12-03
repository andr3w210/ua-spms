@extends('pdf.layout', ['appendix' => '74', 'title' => 'INVENTORY AND INSPECTION REPORT OF UNSERVICEABLE PROPERTY', 'orientation' => 'landscape', 'pageMargins' => '0.55in 0.4in 0.45in 0.4in'])

@section('content')
    @foreach ($pages as $page)
        @include('pdf.partials.status-watermark', ['watermark' => $watermark])
        <div class="rpc-form">
            <p style="text-align:center">As at {{ $disposal->approved_on?->format('Y-m-d') ?? $document->document_date?->format('Y-m-d') }}</p>
            @include('pdf.partials.header-fields', ['rows' => [
                [['label' => 'Entity Name', 'value' => $document->entity_name], ['label' => 'Fund Cluster', 'value' => $document->fund_cluster]],
                [['label' => 'Accountable Officer', 'value' => $accountableOfficer?->name], ['label' => 'Designation', 'value' => $accountableOfficer?->position], ['label' => 'Station', 'value' => $document->office?->name]],
            ]])
            <table class="rpc tight"><thead>
                <tr><th colspan="10">INVENTORY</th><th colspan="9">INSPECTION AND DISPOSAL</th></tr>
                <tr><th>Date Acquired</th><th>Particulars/Articles</th><th>Property No.</th><th>Qty.</th><th>Unit Cost</th><th>Total Cost</th><th>Accumulated Depreciation</th><th>Accumulated Impairment Losses</th><th>Carrying Amount</th><th>Remarks</th><th>Sale</th><th>Transfer</th><th>Destruction</th><th>Others (Specify)</th><th>Total</th><th>Appraised Value</th><th>OR No.</th><th>Record of Sales Amount</th></tr></thead>
                <tbody>@foreach ($page['rows'] as $line)<tr style="height:19pt">
                    <td>{{ $line['date_acquired'] ?? '' }}</td><td>{{ $line['particulars'] ?? '' }}</td><td>{{ $line['property_number'] ?? '' }}</td><td>{{ $line['quantity'] ?? '' }}</td><td>{{ $line['unit_cost'] ?? '' }}</td><td>{{ $line['total_cost'] ?? '' }}</td><td>{{ $line['accumulated_depreciation'] ?? '' }}</td><td>{{ $line['accumulated_impairment'] ?? '' }}</td><td>{{ $line['carrying_amount'] ?? '' }}</td><td>{{ $line['remarks'] ?? '' }}</td><td>{{ $line['sale'] ?? '' }}</td><td>{{ $line['transfer'] ?? '' }}</td><td>{{ $line['destruction'] ?? '' }}</td><td>{{ $line['other'] ?? '' }}</td><td>{{ $line['disposal_total'] ?? '' }}</td><td>{{ $line['appraised_value'] ?? '' }}</td><td></td><td></td>
                </tr>@endforeach</tbody>
            </table>
            @if ($page['is_last'])
                <p style="margin-top:5pt">{{ $findings }}</p>
                <table class="no-border" style="margin-top:8pt"><tr>
                    <td style="width:25%"><strong>Requested by:</strong>@include('pdf.partials.signature-block', ['name' => $accountableOfficer?->name, 'designation' => $accountableOfficer?->position])</td>
                    <td style="width:25%"><strong>Approved by:</strong>@include('pdf.partials.signature-block', ['name' => $approvedBy?->name, 'designation' => $approvedBy?->position])</td>
                    <td style="width:25%"><strong>Inspection Officer:</strong>@include('pdf.partials.signature-block', ['name' => $inspectionOfficer?->name, 'designation' => $inspectionOfficer?->position])</td>
                    <td style="width:25%"><strong>Witness:</strong>@include('pdf.partials.signature-block', ['name' => $witness?->name, 'designation' => $witness?->position])</td>
                </tr></table>
            @endif
            <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        </div>
        @if (! $loop->last)<div style="page-break-after:always"></div>@endif
    @endforeach
@endsection
