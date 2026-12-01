<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Inspection and Acceptance Reports</h2></x-slot>
    <div class="mx-auto max-w-7xl p-6">
        @if (session('status'))<p class="mb-4 rounded bg-green-100 p-3">{{ session('status') }}</p>@endif
        @can('create', \App\Models\Iar::class)<a href="{{ route('iars.create') }}" class="text-indigo-700">Create IAR from PO</a>@endcan
        <div class="mt-4 overflow-x-auto rounded bg-white p-4 shadow">
            <table class="w-full text-left text-sm">
                <thead><tr><th>Number</th><th>Date</th><th>PO</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($iars as $iar)
                        <tr class="border-t">
                            <td><a class="text-indigo-700" href="{{ route('iars.show', $iar) }}">{{ $iar->document->document_number }}</a></td>
                            <td>{{ $iar->document->document_date->format('Y-m-d') }}</td>
                            <td>{{ $iar->purchaseOrder?->po_number ?? 'Legacy' }}</td>
                            <td>{{ $iar->document->reversals->isNotEmpty() ? 'Reversed' : ucwords(str_replace('_', ' ', $iar->document->status)) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-4">No IARs yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="mt-4">{{ $iars->links() }}</div>
        </div>
    </div>
</x-app-layout>
