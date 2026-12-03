<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">PPE depreciation schedule</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if ($errors->any())<div class="rounded bg-red-100 p-3" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <form method="GET" class="rounded bg-white p-4">
            <label>Period <input type="month" name="period" value="{{ $period->format('Y-m') }}" required class="rounded border-gray-300"></label>
            <x-primary-button>Filter</x-primary-button>
        </form>
        <a class="inline-block rounded bg-green-700 px-3 py-2 text-white" href="{{ route('ppe.depreciation.schedule.excel', ['period' => $period->format('Y-m')]) }}">Export Excel</a>
        <div class="overflow-x-auto rounded bg-white p-4 shadow">
            <p class="mb-3 text-sm">Formula amounts are estimates, not postings. Disposed, lost and reversed assets are not projected. Reversed periods are not automatically reposted.</p>
            <table class="w-full text-left text-sm"><thead><tr><th>Property</th><th>Item</th><th>Formula amount</th><th>Net posted</th><th>Posted documents and reversals</th></tr></thead><tbody>
                @forelse ($rows as $row)
                    <tr class="border-t"><td><a class="text-indigo-700" href="{{ route('ppe.show', $row['record']) }}">{{ $row['record']->property_number }}</a></td><td>{{ $row['record']->item->name }}</td><td>{{ $row['formula'] ?? '-' }}</td><td>{{ $row['net'] }}</td><td>
                        @forelse ($row['record']->depreciationEntries as $entry)
                            <p>{{ $entry->document->document_number }}: {{ $entry->amount }} @if ($entry->reversal) / {{ $entry->reversal->document->document_number }}: {{ $entry->reversal->amount }} @endif</p>
                        @empty - @endforelse
                    </td></tr>
                @empty<tr><td colspan="5">No assets with depreciation estimates or entries.</td></tr>@endforelse
            </tbody></table><div class="mt-4">{{ $records->links() }}</div>
        </div>
    </div>
</x-app-layout>
