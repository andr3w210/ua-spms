<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">IAR {{ $iar->document->document_number }}</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if (session('status'))<p class="rounded bg-green-100 p-3">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded bg-red-100 p-4" role="alert"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <div class="rounded bg-white p-4 shadow">
            <a href="{{ route('iars.pdf', $iar) }}" class="rounded bg-indigo-700 px-3 py-2 text-white">Print PDF</a>
            <x-supply-document-metadata :document="$iar->document" />
            <p>PO: {{ $iar->purchaseOrder?->po_number ?? 'Legacy' }}</p>
            <p>Date: {{ $iar->document->document_date->format('Y-m-d') }}</p>
            <p>Status: {{ $iar->document->reversals->isNotEmpty() ? 'Reversed' : ucwords(str_replace('_', ' ', $iar->document->status)) }}</p>
            <ul class="mt-2">@foreach ($iar->document->signatories as $signatory)<li>{{ ucfirst($signatory->role) }}: {{ $signatory->name }}</li>@endforeach</ul>
            @foreach ($iar->document->reversals as $reversal)<p class="mt-2">Reversal {{ $reversal->document_number }} ({{ $reversal->document_date->format('Y-m-d') }}): {{ $reversal->reversal_reason }}</p>@endforeach
            <table class="mt-4 w-full text-left text-sm"><thead><tr><th>Item</th><th>Quantity</th><th>Unit cost</th><th>Classification</th></tr></thead><tbody>@foreach ($iar->items as $line)<tr class="border-t"><td>{{ $line->item->name }}</td><td>{{ $line->quantity }}</td><td>{{ $line->unit_cost }}</td><td>{{ $line->purchaseOrderItem?->classification->value ?? 'Legacy' }}</td></tr>@endforeach</tbody></table>
        </div>
        @can('create', \App\Models\PhysicalCount::class)
            @if ($iar->document->status === 'posted' && $iar->document->reversals->isEmpty() && $iar->items->contains(fn ($line) => $line->purchaseOrderItem?->classification === \App\Enums\ItemClassification::Ppe && ! $line->propertyRecords()->withTrashed()->exists()))
                <form method="POST" action="{{ route('iars.reconcile-ppe', $iar) }}" class="space-y-3 rounded bg-white p-4">
                    @csrf
                    <h3 class="font-semibold">Reconcile previously received PPE</h3>
                    <label>Reconciliation date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                    <label>Current custodian <select name="custodian_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label>
                    <label>Reason <input name="reason" required class="rounded border-gray-300"></label>
                    <x-primary-button>Reconcile</x-primary-button>
                </form>
            @endif
            @if ($iar->document->status === 'posted' && $iar->document->reversals->isEmpty() && $iar->items->contains(fn ($line) => in_array($line->purchaseOrderItem?->classification, [\App\Enums\ItemClassification::SemiExpendableLow, \App\Enums\ItemClassification::SemiExpendableHigh], true) && ! $line->propertyRecords()->withTrashed()->exists()))
                <form method="POST" action="{{ route('iars.reconcile-semi', $iar) }}" class="space-y-3 rounded bg-white p-4">
                    @csrf
                    <h3 class="font-semibold">Reconcile previously received semi-expendable items</h3>
                    <label>Reconciliation date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                    <label>Current custodian <select name="custodian_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label>
                    <label>Reason <input name="reason" required class="rounded border-gray-300"></label>
                    <x-primary-button>Reconcile</x-primary-button>
                </form>
            @endif
        @endcan
            @php($next = ['draft' => 'for_inspection', 'for_inspection' => 'accepted', 'accepted' => 'posted'][$iar->document->status] ?? null)
            @php($ability = ['for_inspection' => 'submit', 'accepted' => 'accept', 'posted' => 'post'][$next] ?? null)
            @if ($next && \Illuminate\Support\Facades\Gate::allows($ability, $iar))
                <form method="POST" action="{{ route('iars.advance', $iar) }}">@csrf <input type="hidden" name="status" value="{{ $next }}"><x-primary-button>{{ ucwords(str_replace('_', ' ', $next)) }}</x-primary-button></form>
            @endif
            @can('reverse', $iar)
            @if ($iar->document->status === 'posted' && $iar->document->reversals->isEmpty())
                <form method="POST" action="{{ route('iars.reverse', $iar) }}" class="space-y-3 rounded bg-white p-4">
                    @csrf
                    <h3 class="font-semibold">Reverse IAR</h3>
                    <label>Reversal date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                    <label>Reason <input name="reason" required class="rounded border-gray-300"></label>
                    <label>Authorized by <select name="signatory_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label>
                    <button class="rounded bg-red-700 px-3 py-2 text-white">Post reversal</button>
                </form>
            @endif
            @endcan
    </div>
</x-app-layout>
