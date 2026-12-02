<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">RIS {{ $ris->document->document_number }}</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if (session('status'))<p class="rounded bg-green-100 p-3">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded bg-red-100 p-4" role="alert"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <div class="rounded bg-white p-4 shadow">
            <a href="{{ route('ris.pdf', $ris) }}" class="rounded bg-indigo-700 px-3 py-2 text-white">Print PDF</a>
            <x-supply-document-metadata :document="$ris->document" />
            <p>Date: {{ $ris->document->document_date->format('Y-m-d') }}</p>
            <p>Purpose: {{ $ris->purpose }}</p>
            <p>Status: {{ $ris->document->reversals->isNotEmpty() ? 'Reversed' : ucfirst($ris->document->status) }}</p>
            @if ($ris->document->status === 'approved' && $ris->approved_by_user_id === null)<p class="mt-2 text-red-700">This legacy approval has no recorded acting user and cannot be issued until it is reviewed and corrected.</p>@endif
            <ul class="mt-2">@foreach ($ris->document->signatories as $signatory)<li>{{ ucwords(str_replace('_', ' ', $signatory->role)) }}: {{ $signatory->name }}</li>@endforeach</ul>
            @foreach ($ris->document->reversals as $reversal)<p class="mt-2">Reversal {{ $reversal->document_number }} ({{ $reversal->document_date->format('Y-m-d') }}): {{ $reversal->reversal_reason }}</p>@endforeach
            <table class="mt-4 w-full text-left text-sm"><thead><tr><th>Item</th><th>Requested</th><th>Issued</th><th>Shortfall</th></tr></thead><tbody>@foreach ($ris->items as $line)<tr class="border-t"><td>{{ $line->item->name }}</td><td>{{ $line->quantity_requested }}</td><td>{{ $line->quantity_issued }}</td><td>{{ bcsub((string) $line->quantity_requested, (string) $line->quantity_issued, 3) }}</td></tr>@endforeach</tbody></table>
        </div>
            @php($next = ['draft' => 'submitted', 'submitted' => 'approved'][$ris->document->status] ?? null)
            @if ($next && \Illuminate\Support\Facades\Gate::allows($next === 'submitted' ? 'submit' : 'approve', $ris))
                <form method="POST" action="{{ route('ris.advance', $ris) }}">@csrf <input type="hidden" name="status" value="{{ $next }}"><x-primary-button>{{ ucfirst($next) }}</x-primary-button></form>
            @endif
            @can('issue', $ris)
            @if ($ris->document->status === 'approved')
                <form method="POST" action="{{ route('ris.issue', $ris) }}" class="space-y-3 rounded bg-white p-4">
                    @csrf
                    <h3 class="font-semibold">Enter quantities to issue</h3>
                    @foreach ($ris->items as $line)<label class="block">{{ $line->item->name }} (requested {{ $line->quantity_requested }}) <input name="quantities[{{ $line->id }}]" value="{{ old('quantities.'.$line->id, $line->quantity_requested) }}" required class="rounded border-gray-300"></label>@endforeach
                    <x-primary-button>Issue</x-primary-button>
                </form>
            @endif
            @endcan
            @can('reverse', $ris)
            @if ($ris->document->status === 'posted' && $ris->document->reversals->isEmpty())
                <form method="POST" action="{{ route('ris.reverse', $ris) }}" class="space-y-3 rounded bg-white p-4">
                    @csrf
                    <h3 class="font-semibold">Reverse RIS</h3>
                    <label>Reversal date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                    <label>Reason <input name="reason" required class="rounded border-gray-300"></label>
                    <label>Authorized by <select name="signatory_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label>
                    <button class="rounded bg-red-700 px-3 py-2 text-white">Post reversal</button>
                </form>
            @endif
            @endcan
    </div>
</x-app-layout>
