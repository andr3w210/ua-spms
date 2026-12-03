<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">PPE property and ledger card: {{ $record->property_number }}</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6"><div class="rounded bg-white p-4 shadow">
        @if (session('status'))<p class="mb-3 rounded bg-green-100 p-3">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded bg-red-100 p-3" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <a class="inline-block rounded bg-indigo-700 px-3 py-2 text-white" href="{{ route('ppe.card.pdf', $record) }}">Print Property Card</a>
        <a class="inline-block rounded bg-indigo-700 px-3 py-2 text-white" href="{{ route('ppe.ledger.pdf', $record) }}">Print PPELC</a>
        <a class="inline-block rounded bg-green-700 px-3 py-2 text-white" href="{{ route('ppe.ledger.excel', $record) }}">Export PPELC Excel</a>
        <a class="inline-block rounded bg-gray-700 px-3 py-2 text-white" href="{{ route('property-labels.pdf', ['record_id' => $record->id]) }}">Print QR Label</a>
        <p>{{ $record->item->name }} | {{ $record->status }}</p>
        <p>Fund: {{ $record->fund->name }} ({{ $record->fund->fund_cluster }})</p>
        <p>Acquired: {{ $record->acquisition_date->format('Y-m-d') }} | Cost: {{ $record->acquisition_cost }}</p>
        <p>Accumulated depreciation: {{ $accumulated }} | Carrying amount: {{ $carryingAmount }}</p>
        <p>Available for use: {{ $record->available_for_use_date?->format('Y-m-d') ?? 'Not recorded' }} | Useful life: {{ $record->useful_life_months ?? 'Not configured' }} months | Residual value: {{ $record->residual_value ?? 'Not configured' }}</p>
        @if ($record->iarItem)<p>IAR: <a class="text-indigo-700" href="{{ route('iars.show', $record->iarItem->iar) }}">{{ $record->iarItem->iar->document->document_number }}</a></p>@endif
        <h3 class="mt-4 font-semibold">Custody history</h3>
        <table class="mt-2 w-full text-left text-sm"><thead><tr><th>Date</th><th>Accountable officer</th><th>Office</th><th>Document</th></tr></thead><tbody>
            @foreach ($record->assignments->sortBy('id') as $assignment)<tr class="border-t"><td>{{ $assignment->assigned_at->format('Y-m-d') }}</td><td>{{ $assignment->employee->name }} @if ($assignment->custody_state === 'ended')(operational custody ended)@endif</td><td>{{ $assignment->office->name }}</td><td>{{ $assignment->document->document_number }}</td></tr>@endforeach
        </tbody></table>
        <h3 class="mt-4 font-semibold">Depreciation entries</h3>
        <table class="mt-2 w-full text-left text-sm"><thead><tr><th>Period</th><th>Document</th><th>Amount</th><th>Reversal</th></tr></thead><tbody>
            @forelse ($record->depreciationEntries as $entry)<tr class="border-t"><td>{{ $entry->period->format('Y-m') }}</td><td>{{ $entry->document->document_number }}</td><td>{{ $entry->amount }}</td><td>@if ($entry->reversal){{ $entry->reversal->document->document_number }}: {{ $entry->reversal->amount }}@else - @endif</td></tr>@empty<tr><td colspan="4">No posted depreciation entries.</td></tr>@endforelse
        </tbody></table>
        @can('manageDepreciation', \App\Models\PropertyRecord::class)
            @if (! $record->available_for_use_date && in_array($record->status, ['available', 'issued', 'missing', 'damaged']))
                <form method="POST" action="{{ route('ppe.depreciation.activate', $record) }}" class="mt-4 space-y-2">
                    @csrf
                    <label>Available-for-use date <input type="date" name="available_for_use_date" required class="rounded border-gray-300"></label>
                    <x-primary-button>Record availability and estimates</x-primary-button>
                </form>
            @endif
            @foreach ($record->depreciationEntries as $entry)
                @if (! $entry->reversal)
                    <form method="POST" action="{{ route('ppe.depreciation.reverse', $entry) }}" class="mt-4 space-y-2 border-t pt-3">
                        @csrf <p>Reverse {{ $entry->document->document_number }} ({{ $entry->period->format('Y-m') }})</p>
                        <label>Date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                        <label>Reason <input name="reason" required maxlength="2000" class="rounded border-gray-300"></label>
                        <button class="rounded bg-red-700 px-3 py-2 text-white">Post reversal</button>
                    </form>
                @endif
            @endforeach
        @endcan
    </div></div>
</x-app-layout>
