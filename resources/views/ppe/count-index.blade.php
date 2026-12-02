<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">RPCPPE physical counts</h2></x-slot>
    <div class="mx-auto max-w-7xl p-6">
        @can('create', \App\Models\PropertyRecord::class)<a class="text-indigo-700" href="{{ route('ppe.counts.create') }}">New count</a>@endcan
        <div class="mt-4 rounded bg-white p-4 shadow"><table class="w-full text-left text-sm"><thead><tr><th>Document</th><th>Date</th><th>Status</th></tr></thead><tbody>
            @forelse ($counts as $count)<tr class="border-t"><td><a class="text-indigo-700" href="{{ route('ppe.counts.show', $count) }}">{{ $count->document->document_number }}</a></td><td>{{ $count->count_date->format('Y-m-d') }}</td><td>{{ $count->document->status }}</td></tr>@empty<tr><td colspan="3">No counts.</td></tr>@endforelse
        </tbody></table><div class="mt-4">{{ $counts->links() }}</div></div>
    </div>
</x-app-layout>
