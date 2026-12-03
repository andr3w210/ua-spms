<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Report of Supplies and Materials Issued</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if ($errors->any())<div class="rounded bg-red-100 p-4" role="alert"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="GET" class="flex flex-wrap gap-3 rounded bg-white p-4">
            <label>Fund <select name="fund_id" required class="block rounded border-gray-300"><option value="">Select</option>@foreach ($funds as $fund)<option value="{{ $fund->id }}" @selected(($filters['fund_id'] ?? '') == $fund->id)>{{ $fund->name }} ({{ $fund->fund_cluster }})</option>@endforeach</select></label>
            <label>From <input type="date" name="from" value="{{ $from }}" required class="block rounded border-gray-300"></label>
            <label>To <input type="date" name="to" value="{{ $to }}" required class="block rounded border-gray-300"></label>
            <button class="rounded bg-indigo-700 px-3 py-2 text-white">Show</button>
        </form>
        @if ($rows !== null)
            <a href="{{ route('reports.rsmi.pdf', ['fund_id' => $filters['fund_id'], 'from' => $from, 'to' => $to]) }}" class="rounded bg-indigo-700 px-3 py-2 text-white">Print PDF</a>
            <a href="{{ route('reports.rsmi.excel', ['fund_id' => $filters['fund_id'], 'from' => $from, 'to' => $to]) }}" class="rounded bg-green-700 px-3 py-2 text-white">Export Excel</a>
            <p class="text-sm">Reversals are shown in the period in which they are posted. Values use FIFO.</p>
            @php($total = '0.00')
            <div class="overflow-x-auto rounded bg-white p-4 shadow"><table class="w-full text-left text-sm"><thead><tr><th>Office</th><th>UACS</th><th>Item</th><th>Quantity</th><th>Amount</th></tr></thead><tbody>
                @forelse ($rows as $row)@php($total = bcadd($total, $row['amount'], 2))<tr class="border-t"><td>{{ $row['office']->name }}</td><td>{{ $row['item']->chartOfAccount->code }}</td><td>{{ $row['item']->name }} ({{ $row['item']->unit->name }})</td><td>{{ $row['quantity'] }}</td><td>{{ $row['amount'] }}</td></tr>@empty<tr><td colspan="5" class="py-4">No issues in this period.</td></tr>@endforelse
            </tbody><tfoot><tr class="border-t font-semibold"><td colspan="4">Total</td><td>{{ $total }}</td></tr></tfoot></table></div>
        @endif
    </div>
</x-app-layout>
