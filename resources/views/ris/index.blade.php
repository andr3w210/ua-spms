<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Requisition and Issue Slips</h2></x-slot>
    <div class="mx-auto max-w-7xl p-6">
        @can('create', \App\Models\Ris::class)<a href="{{ route('ris.create') }}" class="text-indigo-700">Create RIS</a>@endcan
        <div class="mt-4 overflow-x-auto rounded bg-white p-4 shadow">
            <table class="w-full text-left text-sm"><thead><tr><th>Number</th><th>Date</th><th>Status</th></tr></thead><tbody>
                @forelse ($risDocuments as $ris)
                    <tr class="border-t"><td><a class="text-indigo-700" href="{{ route('ris.show', $ris) }}">{{ $ris->document->document_number }}</a></td><td>{{ $ris->document->document_date->format('Y-m-d') }}</td><td>{{ $ris->document->reversals->isNotEmpty() ? 'Reversed' : ucfirst($ris->document->status) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="py-4">No RIS documents yet.</td></tr>
                @endforelse
            </tbody></table>
            <div class="mt-4">{{ $risDocuments->links() }}</div>
        </div>
    </div>
</x-app-layout>
