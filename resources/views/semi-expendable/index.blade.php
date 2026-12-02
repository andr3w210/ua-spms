<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Semi-expendable property</h2></x-slot>
    <div class="mx-auto max-w-7xl p-6">
        @can('create', \App\Models\PhysicalCount::class)
            <a class="mr-4 text-indigo-700" href="{{ route('semi-expendable.documents.create', ['type' => 'ICS']) }}">Issue ICS</a>
            <a class="text-indigo-700" href="{{ route('semi-expendable.documents.create', ['type' => 'RRSP']) }}">Return RRSP</a>
        @endcan
        <a class="ml-4 text-indigo-700" href="{{ route('semi-expendable.counts.index') }}">RPCSP counts</a>
        <a class="ml-4 text-indigo-700" href="{{ route('semi-expendable.registry') }}">RegSPI registry</a>
        <div class="mt-4 overflow-x-auto rounded bg-white p-4 shadow"><table class="w-full text-left text-sm"><thead><tr><th>Property number</th><th>Item</th><th>Status</th><th>Current custodian</th></tr></thead><tbody>
            @forelse ($records as $record)<tr class="border-t"><td><a class="text-indigo-700" href="{{ route('semi-expendable.show', $record) }}">{{ $record->property_number }}</a></td><td>{{ $record->item->name }}</td><td>{{ $record->status }}</td><td>{{ $record->assignments->sortByDesc('id')->first()?->employee?->name ?? 'Missing custody' }}</td></tr>@empty<tr><td colspan="4">No property records.</td></tr>@endforelse
        </tbody></table><div class="mt-4">{{ $records->links() }}</div></div>
    </div>
</x-app-layout>
