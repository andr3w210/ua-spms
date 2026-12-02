@extends('pdf.layout', ['appendix' => '63', 'title' => 'REQUISITION AND ISSUE SLIP'])

@section('content')
    @foreach ($pages as $page)
        @include('pdf.partials.status-watermark', ['watermark' => $watermark])
        @include('pdf.partials.header-fields', ['rows' => [
            [
                ['label' => 'Entity Name', 'value' => $entityName],
                ['label' => 'Fund Cluster', 'value' => $document->fund_cluster],
            ],
            [
                ['label' => 'Division', 'value' => ''],
                ['label' => 'Responsibility Center Code', 'value' => $document->responsibility_center_code],
            ],
            [
                ['label' => 'Office', 'value' => $document->office?->name],
                ['label' => 'RIS No.', 'value' => $document->document_number],
            ],
        ]])
        <table class="tight">
            <thead>
                <tr><th colspan="4">Requisition</th><th colspan="2">Stock Available?</th><th colspan="2">Issue</th></tr>
                <tr>
                    <th>Stock No.</th><th>Unit</th><th>Description</th><th>Quantity</th>
                    <th>Yes</th><th>No</th><th>Quantity</th><th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($page['rows'] as $line)
                    <tr style="height: 16pt">
                        <td>{{ $line['stock_number'] ?? '' }}</td>
                        <td>{{ $line['unit'] ?? '' }}</td>
                        <td>{{ $line['description'] ?? '' }}</td>
                        <td>{{ $line['requested'] ?? '' }}</td>
                        <td></td><td></td>
                        <td>{{ $line['issued'] ?? '' }}</td>
                        <td>{{ $line['remarks'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($page['is_last'])
            <p style="margin-top: 12pt"><strong>Purpose:</strong> {{ $purpose }}</p>
            <table class="no-border" style="margin-top: 12pt">
                <tr>
                    @foreach (['requested_by' => 'Requested by', 'approved_by' => 'Approved by', 'issued_by' => 'Issued by', 'received_by' => 'Received by'] as $role => $label)
                        <td style="width: 25%; vertical-align: top">
                            <strong>{{ $label }}</strong>
                            <p>Signature:</p>
                            @include('pdf.partials.signature-block', [
                                'name' => $signatories[$role]?->name,
                                'designation' => $signatories[$role]?->position,
                            ])
                            <p>Printed Name: {{ $signatories[$role]?->name }}</p>
                            <p>Designation: {{ $signatories[$role]?->position }}</p>
                            <p>Date: {{ $signatories[$role]?->signed_at?->format('Y-m-d') }}</p>
                        </td>
                    @endforeach
                </tr>
            </table>
            <p class="small" style="text-align: right">AO 6/15/02</p>
        @endif
        <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        @if (! $loop->last)<div style="page-break-after: always"></div>@endif
    @endforeach
@endsection
