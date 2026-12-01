<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Report on the Physical Count of Inventories</h2></x-slot>
    <div class="mx-auto max-w-7xl p-6">
        @can('create', \App\Models\PhysicalCount::class)<a href="{{ route('physical-counts.create') }}" class="text-indigo-700">Create physical count</a>@endcan
        <div class="mt-4 overflow-x-auto rounded bg-white p-4 shadow"><table class="w-full text-left text-sm"><thead><tr><th>Number</th><th>Count date</th><th>Status</th></tr></thead><tbody>
            @forelse ($counts as $count)<tr class="border-t"><td><a class="text-indigo-700" href="{{ route('physical-counts.show', $count) }}">{{ $count->document->document_number }}</a></td><td>{{ $count->count_date->format('Y-m-d') }}</td><td>{{ ucfirst($count->document->status) }}</td></tr>@empty<tr><td colspan="3" class="py-4">No physical counts yet.</td></tr>@endforelse
        </tbody></table><div class="mt-4">{{ $counts->links() }}</div></div>
    </div>
</x-app-layout>
