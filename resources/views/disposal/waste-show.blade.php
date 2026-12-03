<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">WMR {{ $document->document_number }}</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">@include('disposal.partials.messages')
        <div class="space-y-3 rounded bg-white p-4 shadow">
            <a class="inline-block rounded bg-indigo-700 px-3 py-2 text-white" href="{{ route('disposal.waste.pdf', $document) }}">Print PDF</a>
            <p>Status: {{ $document->status }} @if ($document->reversals->isNotEmpty()) (reversed) @endif</p>
            <table class="w-full text-left text-sm"><thead><tr><th>Item</th><th>Quantity</th><th>Reason</th></tr></thead><tbody>
                @foreach ($document->wasteItems as $line)<tr class="border-t"><td>{{ $line->item->name }}</td><td>{{ $line->quantity }}</td><td>{{ $line->reason }}</td></tr>@endforeach
            </tbody></table>
            @foreach ($document->signatories as $signatory)<p>{{ $signatory->role }}: {{ $signatory->name }}</p>@endforeach
            @can('create', \App\Models\Disposal::class)
                @if ($document->status === 'draft')<form method="POST" action="{{ route('disposal.waste.submit', $document) }}">@csrf<x-primary-button>Submit</x-primary-button></form>@endif
            @endcan
            @can('approve', \App\Models\Disposal::class)
                @if ($document->status === 'submitted')<form method="POST" action="{{ route('disposal.waste.approve', $document) }}">@csrf<x-primary-button>Approve and issue stock</x-primary-button></form>@endif
            @endcan
            @can('reverse', \App\Models\Disposal::class)
                @if ($document->status === 'posted' && $document->reversals->isEmpty())<form method="POST" action="{{ route('disposal.waste.reverse', $document) }}" class="space-y-2 border-t pt-3">@csrf
                    <label>Date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                    <label>Reason <input name="reason" required class="rounded border-gray-300"></label><x-primary-button>Reverse WMR</x-primary-button>
                </form>@endif
            @endcan
        </div>
    </div>
</x-app-layout>
