@extends('pdf.layout', ['appendix' => '58', 'title' => 'STOCK CARD'])

@section('content')
    @foreach ($pages as $page)
        @include('pdf.partials.header-fields', ['rows' => [
            [
                ['label' => 'Entity Name', 'value' => $entityName],
                ['label' => 'Fund Cluster', 'value' => $fund->fund_cluster],
            ],
            [
                ['label' => 'Item', 'value' => $item->name],
                ['label' => 'Stock No.', 'value' => $item->stock_number],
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
        <p>Opening balance quantity: {{ $openingQuantity }}</p>
        <table class="tight">
            <thead>
                <tr>
                    <th rowspan="2">Date</th><th rowspan="2">Reference</th>
                    <th>Receipt</th><th colspan="2">Issue</th><th>Balance</th>
                    <th rowspan="2">No. of Days to Consume</th>
                </tr>
                <tr><th>Qty.</th><th>Qty.</th><th>Office</th><th>Qty.</th></tr>
            </thead>
            <tbody>
                @foreach ($page['rows'] as $line)
                    <tr style="height: 16pt">
                        <td>{{ $line['date'] ?? '' }}</td>
                        <td>{{ $line['reference'] ?? '' }}</td>
                        <td>{{ $line['receipt_quantity'] ?? '' }}</td>
                        <td>{{ $line['issue_quantity'] ?? '' }}</td>
                        <td>{{ $line['office'] ?? '' }}</td>
                        <td>{{ $line['balance_quantity'] ?? '' }}</td>
                        <td></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($page['is_last'])
            <p style="margin-top: 8pt"><strong>Closing balance quantity:</strong> {{ $closingQuantity }}</p>
        @endif
        <div class="page-number">Page {{ $page['page'] }} of {{ $page['pages'] }}</div>
        @if (! $loop->last)<div style="page-break-after: always"></div>@endif
    @endforeach
@endsection
