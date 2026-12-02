<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">New RPCPPE physical count</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if ($errors->any())<div class="rounded bg-red-100 p-4" role="alert"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="GET" class="space-y-3 rounded bg-white p-4">
            <label>Fund <select name="fund_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($funds as $fund)<option value="{{ $fund->id }}" @selected(($filters['fund_id'] ?? '') == $fund->id)>{{ $fund->name }}</option>@endforeach</select></label>
            <label>Office <select name="office_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($offices as $office)<option value="{{ $office->id }}" @selected(($filters['office_id'] ?? '') == $office->id)>{{ $office->name }}</option>@endforeach</select></label>
            <x-primary-button>Load inventory</x-primary-button>
        </form>
        @if (isset($filters['fund_id'], $filters['office_id']))
            @if ($records->isEmpty())<p>No recorded PPE items in this office and fund. Document any unrecorded assets below.</p>@endif
            @php($oldSurpluses = old('surpluses', []))
            @php($oldSurpluses = is_array($oldSurpluses) ? array_values(array_filter($oldSurpluses, 'is_array')) : [])
            <form method="POST" action="{{ route('ppe.counts.store') }}" class="space-y-4 rounded bg-white p-4" x-data='{ surpluses: @json($oldSurpluses) }'>
                @csrf
                <input type="hidden" name="fund_id" value="{{ $filters['fund_id'] }}">
                <input type="hidden" name="office_id" value="{{ $filters['office_id'] }}">
                <label>Date <input type="date" name="count_date" value="{{ old('count_date', date('Y-m-d')) }}" required class="rounded border-gray-300"></label>
                <label>Responsibility center code <input name="responsibility_center_code" value="{{ old('responsibility_center_code') }}" required class="rounded border-gray-300"></label>
                <label>Counted by <select name="counted_by" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}" @selected(old('counted_by') == $employee->id)>{{ $employee->name }}</option>@endforeach</select></label>
                <p>Approved missing items are flagged for investigation; custody and book value are retained.</p>
                <div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th>Property</th><th>Item</th><th>Custodian</th><th>Count result</th><th>Remarks</th></tr></thead><tbody>
                    @foreach ($records as $record)
                        <tr class="border-t">
                            <td>{{ $record->property_number }}<input type="hidden" name="items[{{ $loop->index }}][property_record_id]" value="{{ $record->id }}"><input type="hidden" name="items[{{ $loop->index }}][assignment_id]" value="{{ $record->currentAssignment->id }}"></td>
                            <td>{{ $record->item->name }}</td><td>{{ $record->currentAssignment->employee->name }}</td>
                            <td><select name="items[{{ $loop->index }}][found]" required class="rounded border-gray-300"><option value="">Select</option><option value="1" @selected(old("items.$loop->index.found") === '1')>Found</option><option value="0" @selected(old("items.$loop->index.found") === '0')>Missing</option></select></td>
                            <td><input name="items[{{ $loop->index }}][remarks]" value="{{ old("items.$loop->index.remarks") }}" class="rounded border-gray-300"></td>
                        </tr>
                    @endforeach
                </tbody></table></div>
                <h3 class="font-semibold">Unrecorded assets found</h3>
                <p>Each asset requires an existing property item, known acquisition date, documented valuation and evidence. Approval creates a correction, not a PO.</p>
                <template x-for="(surplus, key) in surpluses" :key="key">
                    <fieldset class="space-y-2 rounded border p-3">
                        <legend>Surplus asset</legend>
                        <label>Property item <select :name="'surpluses[' + key + '][item_id]'" x-model="surplus.item_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($items as $item)<option value="{{ $item->id }}">{{ $item->name }} ({{ $item->stock_number }})</option>@endforeach</select></label>
                        <label>Current custodian <select :name="'surpluses[' + key + '][custodian_id]'" x-model="surplus.custodian_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label>
                        <label>Acquisition date <input type="date" :name="'surpluses[' + key + '][acquisition_date]'" x-model="surplus.acquisition_date" required class="rounded border-gray-300"></label>
                        <label>Valuation <input type="number" step="0.01" min="0.01" :name="'surpluses[' + key + '][valuation]'" x-model="surplus.valuation" required class="rounded border-gray-300"></label>
                        <label>Valuation basis <input :name="'surpluses[' + key + '][valuation_basis]'" x-model="surplus.valuation_basis" required maxlength="2000" class="rounded border-gray-300"></label>
                        <label>Evidence <input :name="'surpluses[' + key + '][evidence]'" x-model="surplus.evidence" required maxlength="2000" class="rounded border-gray-300"></label>
                        <button type="button" class="text-red-700" @click="surpluses.splice(key, 1)">Remove</button>
                    </fieldset>
                </template>
                <button type="button" class="rounded border px-3 py-2" @click="surpluses.push({ item_id: '', custodian_id: '', acquisition_date: '', valuation: '', valuation_basis: '', evidence: '' })">Add surplus</button>
                <x-primary-button>Create draft</x-primary-button>
            </form>
        @endif
    </div>
</x-app-layout>
