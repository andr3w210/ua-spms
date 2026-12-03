<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">RPCSP {{ $count->document->document_number }}</h2></x-slot>
    <div class="mx-auto max-w-7xl p-6"><div class="overflow-x-auto rounded bg-white p-4 shadow">
        <a class="inline-block rounded bg-indigo-700 px-3 py-2 text-white" href="{{ route('semi-expendable.counts.pdf', $count) }}">Print RPCSP</a>
        <a class="inline-block rounded bg-green-700 px-3 py-2 text-white" href="{{ route('semi-expendable.counts.excel', $count) }}">Export RPCSP Excel</a>
        @if (session('status'))<p class="mb-3 rounded bg-green-100 p-3">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded bg-red-100 p-3" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <x-supply-document-metadata :document="$count->document" />
        <p>Count date: {{ $count->count_date->format('Y-m-d') }}</p>
        @foreach ($count->document->reversals as $reversal)<p>Reversed by {{ $reversal->document_number }} ({{ $reversal->document_date->format('Y-m-d') }}): {{ $reversal->reversal_reason }}. Authorized by {{ $reversal->signatories->firstWhere('role', 'authorized_by')?->name }}.</p>@endforeach
        @foreach ($count->document->signatories as $signatory)<p>Counted by: {{ $signatory->name }}</p>@endforeach
        <p>Missing items are reported for investigation; custody and status are not changed.</p>
        <table class="mt-4 w-full text-left text-sm"><thead><tr><th>Property</th><th>Item</th><th>Custodian at count</th><th>Result</th><th>Remarks</th></tr></thead><tbody>
            @foreach ($count->propertyItems as $line)<tr class="border-t"><td><a class="text-indigo-700" href="{{ route('semi-expendable.show', $line->propertyRecord) }}">{{ $line->propertyRecord->property_number }}</a></td><td>{{ $line->propertyRecord->item->name }}</td><td>{{ $line->assignment->employee->name }}</td><td>{{ $line->found ? 'Found' : 'Missing' }}</td><td>{{ $line->remarks }}</td></tr>@endforeach
        </tbody></table>
    </div>
    @can('create', \App\Models\PhysicalCount::class)
        @if ($count->document->reversals->isEmpty())
            <form method="POST" action="{{ route('semi-expendable.counts.reverse', $count) }}" class="mt-4 space-y-3 rounded bg-white p-4">
                @csrf
                <h3 class="font-semibold">Reverse count</h3>
                <label>Date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                <label>Reason <input name="reason" required class="rounded border-gray-300"></label>
                <label>Authorized by <select name="signatory_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label>
                <button class="rounded bg-red-700 px-3 py-2 text-white">Post reversal</button>
            </form>
        @endif
    @endcan
    </div>
</x-app-layout>
