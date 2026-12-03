<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">RPCPPE {{ $count->document->document_number }}</h2></x-slot>
    <div class="mx-auto max-w-7xl p-6"><div class="overflow-x-auto rounded bg-white p-4 shadow">
        <a class="inline-block rounded bg-indigo-700 px-3 py-2 text-white" href="{{ route('ppe.counts.pdf', $count) }}">Print RPCPPE</a>
        <a class="inline-block rounded bg-green-700 px-3 py-2 text-white" href="{{ route('ppe.counts.excel', $count) }}">Export RPCPPE Excel</a>
        @if (session('status'))<p class="mb-3 rounded bg-green-100 p-3">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="rounded bg-red-100 p-3" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <x-supply-document-metadata :document="$count->document" />
        <p>Count date: {{ $count->count_date->format('Y-m-d') }} | Status: {{ $count->document->status }}</p>
        @foreach ($count->document->signatories as $signatory)<p>{{ ucwords(str_replace('_', ' ', $signatory->role)) }}: {{ $signatory->name }}</p>@endforeach
        @if ($count->adjustmentDocument)<p>Adjustment: {{ $count->adjustmentDocument->document_number }} @foreach ($count->adjustmentDocument->reversals as $reversal)(reversed by {{ $reversal->document_number }})@endforeach</p>@endif
        <table class="mt-4 w-full text-left text-sm"><thead><tr><th>Property</th><th>Item</th><th>Custodian at count</th><th>Result / variance</th><th>Remarks</th></tr></thead><tbody>
            @foreach ($count->propertyItems as $line)<tr class="border-t"><td><a class="text-indigo-700" href="{{ route('ppe.show', $line->propertyRecord) }}">{{ $line->propertyRecord->property_number }}</a></td><td>{{ $line->propertyRecord->item->name }}</td><td>{{ $line->assignment->employee->name }}</td><td>{{ $line->found ? 'Found / 0' : 'Missing / -1' }}</td><td>{{ $line->remarks }}</td></tr>@endforeach
        </tbody></table>
        <h3 class="mt-4 font-semibold">Unrecorded assets found</h3>
        <table class="mt-2 w-full text-left text-sm"><thead><tr><th>Item</th><th>Variance</th><th>Custodian</th><th>Acquired</th><th>Valuation</th><th>Basis</th><th>Evidence</th><th>Property</th></tr></thead><tbody>
            @forelse ($count->ppeSurpluses as $surplus)<tr class="border-t"><td>{{ $surplus->item->name }}</td><td>+1</td><td>{{ $surplus->custodian->name }}</td><td>{{ $surplus->acquisition_date->format('Y-m-d') }}</td><td>{{ $surplus->valuation }}</td><td>{{ $surplus->valuation_basis }}</td><td>{{ $surplus->evidence }}</td><td>@if ($surplus->propertyRecord)<a class="text-indigo-700" href="{{ route('ppe.show', $surplus->propertyRecord) }}">{{ $surplus->propertyRecord->property_number }}</a>@else Pending approval @endif</td></tr>@empty<tr><td colspan="8">No surplus assets.</td></tr>@endforelse
        </tbody></table>
    </div>
    @can('create', \App\Models\PropertyRecord::class)
        @if ($count->document->status === 'draft')
            <form method="POST" action="{{ route('ppe.counts.submit', $count) }}" class="mt-4">@csrf <x-primary-button>Submit</x-primary-button></form>
        @endif
        @if ($count->adjustmentDocument && $count->adjustmentDocument->reversals->isEmpty())
            <form method="POST" action="{{ route('ppe.counts.reverse-adjustment', $count) }}" class="mt-4 space-y-3 rounded bg-white p-4">
                @csrf <h3 class="font-semibold">Reverse adjustment</h3>
                <label>Date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                <label>Reason <input name="reason" required class="rounded border-gray-300"></label>
                <label>Authorized by <select name="signatory_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label>
                <button class="rounded bg-red-700 px-3 py-2 text-white">Post reversal</button>
            </form>
        @endif
    @endcan
    @can('approveCount', [\App\Models\PropertyRecord::class, $count])
        @if ($count->document->status === 'submitted')
            <form method="POST" action="{{ route('ppe.counts.approve', $count) }}" class="mt-4 space-y-3 rounded bg-white p-4">
                @csrf <label>Adjustment date <input type="date" name="adjustment_date" required class="rounded border-gray-300"></label>
                <x-primary-button>Approve count</x-primary-button>
            </form>
        @endif
    @endcan
    </div>
</x-app-layout>
