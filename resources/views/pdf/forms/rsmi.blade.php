@extends('pdf.layout', ['appendix' => '64', 'title' => 'REPORT OF SUPPLIES AND MATERIALS ISSUED'])

@section('content')
    @foreach ($pages as $page)
        <div class="rsmi">
        @include('pdf.partials.header-fields', ['rows' => [
            [
                ['label' => 'Entity Name', 'value' => $entityName],
                ['label' => 'Serial No.', 'value' => ''],
            ],
            [
                ['label' => 'Fund Cluster', 'value' => $fund->fund_cluster],
                ['label' => 'Date', 'value' => $dateLabel],
            ],
        ]])
        @if (! $page['is_recap_page'])
            <table class="tight">
                <thead>
                    <tr>
                        <th colspan="6">To be filled up by the Supply and/or Property Division/Unit</th>
                        <th colspan="2">To be filled up by the Accounting Division/Unit</th>
                    </tr>
                    <tr>
                        <th>RIS No.</th><th>Responsibility Center Code</th><th>Stock No.</th>
                        <th>Item</th><th>Unit</th><th>Quantity Issued</th><th>Unit Cost</th><th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($page['rows'] as $line)
                        <tr style="height: 10.5pt">
                            <td>{{ $line['ris_number'] ?? '' }}</td>
                            <td>{{ $line['responsibility_center_code'] ?? '' }}</td>
                            <td>{{ $line['stock_number'] ?? '' }}</td>
                            <td>{{ $line['item'] ?? '' }}</td>
                            <td>{{ $line['unit'] ?? '' }}</td>
                            <td>{{ $line['quantity'] ?? '' }}</td>
                            <td>{{ $line['unit_cost'] ?? '' }}</td>
                            <td>{{ $line['amount'] ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if ($page['is_recap_page'] || $page['is_last'])
            <table class="tight" style="margin-top: 10pt">
                <thead>
                    <tr><th colspan="2">Recapitulation</th><th colspan="3">Recapitulation</th></tr>
                    <tr><th>Stock No.</th><th>Quantity</th><th>Unit Cost</th><th>Total Cost</th><th>UACS Object Code</th></tr>
                </thead>
                <tbody>
                    @foreach ($page['is_recap_page'] ? $page['rows'] : $recapitulation as $row)
                        <tr style="height: 9pt">
                            <td>{{ $row['stock_number'] }}</td><td>{{ $row['quantity'] }}</td><td>{{ $row['unit_cost'] }}</td>
                            <td>{{ $row['total_cost'] }}</td><td>{{ $row['uacs_object_code'] }}</td>
                        </tr>
                    @endforeach
                    @if ($page['is_last'])
                        <tr><th colspan="3">Total</th><th>{{ $recapitulationTotal ?? '0.00' }}</th><td></td></tr>
                    @endif
                </tbody>
            </table>
            @if ($page['is_last'])
                <p style="margin-top: 10pt">I hereby certify to the correctness of the above information.</p>
                <table class="no-border">
                    <tr>
                        <td style="width: 55%">
                            @include('pdf.partials.signature-block', ['name' => '', 'designation' => ''])
                            <div class="signature-caption">Signature over Printed Name of Supply and/or Property Custodian</div>
                        </td>
                        <td style="width: 35%">
                            <strong>Posted by:</strong>
                            @include('pdf.partials.signature-block', ['name' => '', 'designation' => ''])
                            <div class="signature-caption">Signature over Printed Name of Designated Accounting Staff</div>
                        </td>
                        <td style="width: 10%">Date: ______________</td>
                    </tr>
                </table>
            @endif
        @endif
        <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        </div>
        @if (! $loop->last)<div style="page-break-after: always"></div>@endif
    @endforeach
@endsection
