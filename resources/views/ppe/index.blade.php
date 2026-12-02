<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Property, plant and equipment</h2></x-slot>
    <div class="mx-auto max-w-7xl p-6">
        @can('create', \App\Models\PropertyRecord::class)
            @foreach (['PAR' => 'Issue PAR', 'RRPPE' => 'Return RRPPE', 'PTR' => 'Transfer PTR'] as $type => $label)
                <a class="mr-4 text-indigo-700" href="{{ route('ppe.documents.create', ['type' => $type]) }}">{{ $label }}</a>
            @endforeach
        @endcan
        <a class="mr-4 text-indigo-700" href="{{ route('ppe.registry') }}">PPE registry</a>
        <a class="mr-4 text-indigo-700" href="{{ route('ppe.counts.index') }}">RPCPPE counts</a>
        <a class="mr-4 text-indigo-700" href="{{ route('ppe.depreciation.schedule') }}">Depreciation schedule</a>
        <div class="mt-4 overflow-x-auto rounded bg-white p-4 shadow"><table class="w-full text-left text-sm"><thead><tr><th>Property number</th><th>Item</th><th>Status</th><th>Current custodian</th></tr></thead><tbody>
            @forelse ($records as $record)<tr class="border-t"><td><a class="text-indigo-700" href="{{ route('ppe.show', $record) }}">{{ $record->property_number }}</a></td><td>{{ $record->item->name }}</td><td>{{ $record->status }}</td><td>{{ $record->currentAssignment?->employee?->name ?? 'Missing custody' }}</td></tr>@empty<tr><td colspan="4">No PPE records.</td></tr>@endforelse
        </tbody></table><div class="mt-4">{{ $records->links() }}</div></div>
    </div>
</x-app-layout>
