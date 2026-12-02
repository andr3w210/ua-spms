@extends('pdf.layout', ['appendix' => '57', 'title' => 'SUPPLIES LEDGER CARD'])

@section('content')
    @foreach ($pages as $page)
        <div class="slc">
            @include('pdf.partials.header-fields', ['rows' => [
                [
                    ['label' => 'Entity Name', 'value' => $entityName],
                    ['label' => 'Fund Cluster', 'value' => $fund->fund_cluster],
                ],
                [
                    ['label' => 'Item', 'value' => $item->name],
                    ['label' => 'Item Code', 'value' => $item->stock_number],
                ],
                [
                    ['label' => 'Description', 'value' => $item->description],
                    ['label' => 'Re-order Point', 'value' => $reorderPoint],
                ],
                [
                    ['label' => 'Unit of Measurement', 'value' => $item->unit?->name],
                    ['label' => 'Period', 'value' => $from.' to '.$to],
                ],
            ]])
            <p>Opening balance: {{ $openingQuantity }} qty. / {{ $openingValue }} total cost</p>
            <table class="slc tight">
                <colgroup>
                    <col style="width: 10%"><col style="width: 14%">
                    <col style="width: 6%"><col style="width: 8%"><col style="width: 8%">
                    <col style="width: 6%"><col style="width: 8%"><col style="width: 8%">
                    <col style="width: 6%"><col style="width: 8%"><col style="width: 8%">
                    <col style="width: 10%">
                </colgroup>
                <thead>
                    <tr>
                        <th rowspan="2">Date</th><th rowspan="2">Reference</th>
                        <th colspan="3">Receipt</th><th colspan="3">Issue</th>
                        <th colspan="3">Balance</th><th rowspan="2">No. of Days to Consume</th>
                    </tr>
                    <tr>
                        <th>Qty.</th><th>Unit Cost</th><th>Total Cost</th>
                        <th>Qty.</th><th>Unit Cost</th><th>Total Cost</th>
                        <th>Qty.</th><th>Unit Cost</th><th>Total Cost</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($page['rows'] as $line)
                        <tr style="height: 14pt">
                            <td>{{ $line['date'] ?? '' }}</td><td>{{ $line['reference'] ?? '' }}</td>
                            <td>{{ $line['receipt_quantity'] ?? '' }}</td><td>{{ $line['receipt_unit_cost'] ?? '' }}</td><td>{{ $line['receipt_total_cost'] ?? '' }}</td>
                            <td>{{ $line['issue_quantity'] ?? '' }}</td><td>{{ $line['issue_unit_cost'] ?? '' }}</td><td>{{ $line['issue_total_cost'] ?? '' }}</td>
                            <td>{{ $line['balance_quantity'] ?? '' }}</td><td>{{ $line['balance_unit_cost'] ?? '' }}</td><td>{{ $line['balance_total_cost'] ?? '' }}</td>
                            <td></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($page['is_last'])
                <p style="margin-top: 6pt"><strong>Closing balance:</strong> {{ $closingQuantity }} qty. / {{ $closingValue }} total cost</p>
            @endif
            <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        </div>
        @if (! $loop->last)<div style="page-break-after: always"></div>@endif
    @endforeach
@endsection
