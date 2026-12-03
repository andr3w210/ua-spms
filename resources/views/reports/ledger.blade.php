<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">{{ $showValues ? 'Supplies Ledger Card' : 'Stock Card' }}</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if ($errors->any())<div class="rounded bg-red-100 p-4" role="alert"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="GET" class="flex flex-wrap gap-3 rounded bg-white p-4">
            <label>Fund <select name="fund_id" required class="block rounded border-gray-300"><option value="">Select</option>@foreach ($funds as $fund)<option value="{{ $fund->id }}" @selected(($filters['fund_id'] ?? '') == $fund->id)>{{ $fund->name }} ({{ $fund->fund_cluster }})</option>@endforeach</select></label>
            <label>Item <select name="item_id" required class="block rounded border-gray-300"><option value="">Select</option>@foreach ($items as $item)<option value="{{ $item->id }}" @selected(($filters['item_id'] ?? '') == $item->id)>{{ $item->stock_number }} - {{ $item->name }}</option>@endforeach</select></label>
            <label>From <input type="date" name="from" value="{{ $from }}" required class="block rounded border-gray-300"></label>
            <label>To <input type="date" name="to" value="{{ $to }}" required class="block rounded border-gray-300"></label>
            <button class="rounded bg-indigo-700 px-3 py-2 text-white">Show</button>
        </form>
        @if ($ledger !== null)
            <div class="overflow-x-auto rounded bg-white p-4 shadow">
                <a href="{{ route($showValues ? 'reports.supplies-ledger.pdf' : 'reports.stock-card.pdf', [
                    'fund_id' => $filters['fund_id'],
                    'item_id' => $filters['item_id'],
                    'from' => $from,
                    'to' => $to,
                ]) }}" class="rounded bg-indigo-700 px-3 py-2 text-white">Print PDF</a>
                <a href="{{ route($showValues ? 'reports.supplies-ledger.excel' : 'reports.stock-card.excel', ['fund_id' => $filters['fund_id'], 'item_id' => $filters['item_id'], 'from' => $from, 'to' => $to]) }}" class="rounded bg-green-700 px-3 py-2 text-white">Export Excel</a>
                <p>Opening quantity: {{ $ledger['opening_quantity'] }} @if ($showValues) | Opening value: {{ $ledger['opening_value'] }} @endif</p>
                <table class="mt-4 w-full text-left text-sm">
                    <thead><tr><th>Date</th><th>Document</th><th>Quantity change</th>@if ($showValues)<th>Value change</th>@endif<th>Balance quantity</th>@if ($showValues)<th>Balance value</th>@endif</tr></thead>
                    <tbody>@foreach ($ledger['entries'] as $entry)<tr class="border-t"><td>{{ $entry['movement']->movement_date->format('Y-m-d') }}</td><td>{{ $entry['movement']->document->document_number }}</td><td>{{ $entry['movement']->quantity }}</td>@if ($showValues)<td>{{ $entry['amount'] }}</td>@endif<td>{{ $entry['balance_quantity'] }}</td>@if ($showValues)<td>{{ $entry['balance_value'] }}</td>@endif</tr>@endforeach</tbody>
                </table>
                <p class="mt-4">Closing quantity: {{ $ledger['closing_quantity'] }} @if ($showValues) | Closing value: {{ $ledger['closing_value'] }} @endif</p>
            </div>
        @endif
    </div>
</x-app-layout>
