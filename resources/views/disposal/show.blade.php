<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">IIRUP {{ $disposal->document->document_number }}</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">@include('disposal.partials.messages')
        <div class="space-y-3 rounded bg-white p-4 shadow">
            <a class="inline-block rounded bg-indigo-700 px-3 py-2 text-white" href="{{ route('disposal.iirup.pdf', $disposal) }}">Print PDF</a>
            <p>Status: {{ $disposal->document->status }} @if ($disposal->document->reversals->isNotEmpty()) (reversed) @endif</p>
            <p>Mode: {{ $disposal->mode }} | Evidence: {{ $disposal->mode_details }}</p>
            <table class="w-full text-left text-sm"><thead><tr><th>Property</th><th>Condition</th><th>Appraised</th><th>Carrying amount at disposal</th></tr></thead><tbody>
                @foreach ($disposal->items as $line)<tr class="border-t"><td>{{ $line->propertyRecord->property_number }} - {{ $line->propertyRecord->item->name }}</td><td>{{ $line->condition }}</td><td>{{ $line->appraised_value }}</td><td>{{ $line->carrying_amount ?? 'Not yet disposed' }}</td></tr>@endforeach
            </tbody></table>
            <h3 class="font-semibold">Inspection committee and findings</h3>@foreach ($disposal->inspections as $inspection)<p>{{ $inspection->employee->name }}: {{ $inspection->findings }}</p>@endforeach
            @foreach ($disposal->document->signatories as $signatory)<p>{{ $signatory->role }}: {{ $signatory->name }}</p>@endforeach
            @can('create', \App\Models\Disposal::class)
                @if ($disposal->document->status === 'draft')<form method="POST" action="{{ route('disposal.iirup.submit', $disposal) }}">@csrf<x-primary-button>Submit</x-primary-button></form>@endif
            @endcan
            @can('review', \App\Models\Disposal::class)
                @if ($disposal->document->status === 'submitted')<form method="POST" action="{{ route('disposal.iirup.review', $disposal) }}">@csrf<x-primary-button>Review</x-primary-button></form>@endif
            @endcan
            @can('approve', \App\Models\Disposal::class)
                @if ($disposal->document->status === 'reviewed')<form method="POST" action="{{ route('disposal.iirup.approve', $disposal) }}">@csrf<label>Disposal approval date <input type="date" name="approved_on" required class="rounded border-gray-300"></label><x-primary-button>Approve disposal</x-primary-button></form>@endif
            @endcan
            @can('reverse', \App\Models\Disposal::class)
                @if ($disposal->document->status === 'posted' && $disposal->document->reversals->isEmpty())<form method="POST" action="{{ route('disposal.iirup.reverse', $disposal) }}" class="space-y-2 border-t pt-3">@csrf
                    <label>Date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                    <label>Reason <input name="reason" required class="rounded border-gray-300"></label><x-primary-button>Reverse disposal</x-primary-button>
                </form>@endif
            @endcan
        </div>
    </div>
</x-app-layout>
