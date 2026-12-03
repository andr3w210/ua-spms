<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Physical count {{ $count->document->document_number }}</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if (session('status'))<p class="rounded bg-green-100 p-3">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded bg-red-100 p-4" role="alert"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <div class="overflow-x-auto rounded bg-white p-4 shadow">
            <a href="{{ route('physical-counts.pdf', $count) }}" class="rounded bg-indigo-700 px-3 py-2 text-white">Print PDF</a>
            <a href="{{ route('physical-counts.excel', $count) }}" class="rounded bg-green-700 px-3 py-2 text-white">Export Excel</a>
            <x-supply-document-metadata :document="$count->document" />
            <p>Count date: {{ $count->count_date->format('Y-m-d') }} | Status: {{ ucfirst($count->document->status) }}</p>
            @if ($count->adjustmentDocument)<p>Adjustment: {{ $count->adjustmentDocument->document_number }}{{ $count->adjustmentDocument->reversals->isNotEmpty() ? ' (reversed)' : '' }}</p>@endif
            @if ($count->adjustmentDocument)@foreach ($count->adjustmentDocument->reversals as $reversal)<p>Reversal {{ $reversal->document_number }} ({{ $reversal->document_date->format('Y-m-d') }}): {{ $reversal->reversal_reason }}</p>@endforeach @endif
            <ul class="mt-2">@foreach ($count->document->signatories as $signatory)<li>{{ ucwords(str_replace('_', ' ', $signatory->role)) }}: {{ $signatory->name }}</li>@endforeach</ul>
            <table class="mt-4 w-full text-left text-sm"><thead><tr><th>Item</th><th>Recorded</th><th>Counted</th><th>Variance</th><th>Surplus unit cost</th><th>Valuation basis</th></tr></thead><tbody>
                @foreach ($count->items as $line)<tr class="border-t"><td>{{ $line->item->name }}</td><td>{{ $line->recorded_quantity }}</td><td>{{ $line->counted_quantity }}</td><td>{{ bcsub((string) $line->counted_quantity, (string) $line->recorded_quantity, 3) }}</td><td>{{ $line->adjustment_unit_cost }}</td><td>{{ $line->valuation_basis }}</td></tr>@endforeach
            </tbody></table>
        </div>
        @can('update', $count)
            @if ($count->document->status === 'draft')
                <form method="POST" action="{{ route('physical-counts.submit', $count) }}">@csrf <x-primary-button>Submit</x-primary-button></form>
            @elseif ($count->document->status === 'submitted')
                <form method="POST" action="{{ route('physical-counts.approve', $count) }}" class="rounded bg-white p-4">@csrf <label>Adjustment date <input type="date" name="adjustment_date" required class="rounded border-gray-300"></label> <x-primary-button>Approve and post adjustments</x-primary-button></form>
            @elseif ($count->adjustmentDocument && $count->adjustmentDocument->reversals->isEmpty())
                <form method="POST" action="{{ route('physical-counts.reverse-adjustment', $count) }}" class="space-y-3 rounded bg-white p-4">
                    @csrf
                    <h3 class="font-semibold">Reverse adjustment</h3>
                    <label>Reversal date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                    <label>Reason <input name="reason" required class="rounded border-gray-300"></label>
                    <label>Authorized by <select name="signatory_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label>
                    <button class="rounded bg-red-700 px-3 py-2 text-white">Post reversal</button>
                </form>
            @endif
        @endcan
    </div>
</x-app-layout>
