<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Loss and disposal</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-5 p-6">
        @can('create', \App\Models\Disposal::class)
            <div class="space-x-4"><a class="text-indigo-700" href="{{ route('disposal.loss.create') }}">Prepare RLSDDP</a><a class="text-indigo-700" href="{{ route('disposal.iirup.create') }}">Prepare IIRUP</a><a class="text-indigo-700" href="{{ route('disposal.waste.create') }}">Prepare WMR</a></div>
        @endcan
        <section class="rounded bg-white p-4 shadow"><h3 class="font-semibold">Loss reports</h3>
            <table class="w-full text-left text-sm"><thead><tr><th>Document</th><th>Property</th><th>Type</th><th>Status</th></tr></thead><tbody>
                @forelse ($reports as $report)<tr class="border-t"><td><a class="text-indigo-700" href="{{ route('disposal.loss.show', $report) }}">{{ $report->document->document_number }}</a></td><td>{{ $report->propertyRecord->property_number }}</td><td>{{ $report->incident_type }}</td><td>{{ $report->document->status }}</td></tr>@empty<tr><td colspan="4">No loss reports.</td></tr>@endforelse
            </tbody></table>{{ $reports->links() }}
        </section>
        <section class="rounded bg-white p-4 shadow"><h3 class="font-semibold">IIRUP</h3>
            <table class="w-full text-left text-sm"><thead><tr><th>Document</th><th>Date</th><th>Status</th></tr></thead><tbody>
                @forelse ($disposals as $disposal)<tr class="border-t"><td><a class="text-indigo-700" href="{{ route('disposal.iirup.show', $disposal) }}">{{ $disposal->document->document_number }}</a></td><td>{{ $disposal->document->document_date->format('Y-m-d') }}</td><td>{{ $disposal->document->status }}</td></tr>@empty<tr><td colspan="3">No disposal reports.</td></tr>@endforelse
            </tbody></table>{{ $disposals->links() }}
        </section>
        <section class="rounded bg-white p-4 shadow"><h3 class="font-semibold">WMR</h3>
            <table class="w-full text-left text-sm"><thead><tr><th>Document</th><th>Date</th><th>Status</th></tr></thead><tbody>
                @forelse ($wastes as $document)<tr class="border-t"><td><a class="text-indigo-700" href="{{ route('disposal.waste.show', $document) }}">{{ $document->document_number }}</a></td><td>{{ $document->document_date->format('Y-m-d') }}</td><td>{{ $document->status }}</td></tr>@empty<tr><td colspan="3">No waste reports.</td></tr>@endforelse
            </tbody></table>{{ $wastes->links() }}
        </section>
    </div>
</x-app-layout>
