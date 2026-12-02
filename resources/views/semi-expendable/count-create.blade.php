<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">New RPCSP physical count</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if ($errors->any())<div class="rounded bg-red-100 p-4" role="alert"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="GET" class="space-y-3 rounded bg-white p-4">
            <label>Fund <select name="fund_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($funds as $fund)<option value="{{ $fund->id }}" @selected(($filters['fund_id'] ?? '') == $fund->id)>{{ $fund->name }}</option>@endforeach</select></label>
            <label>Office <select name="office_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($offices as $office)<option value="{{ $office->id }}" @selected(($filters['office_id'] ?? '') == $office->id)>{{ $office->name }}</option>@endforeach</select></label>
            <x-primary-button>Load inventory</x-primary-button>
        </form>
        @if (isset($filters['fund_id'], $filters['office_id']))
            @if ($records->isEmpty())<p>No current semi-expendable items in this office and fund.</p>@else
            <form method="POST" action="{{ route('semi-expendable.counts.store') }}" class="space-y-4 rounded bg-white p-4">
                @csrf
                <input type="hidden" name="fund_id" value="{{ $filters['fund_id'] }}">
                <input type="hidden" name="office_id" value="{{ $filters['office_id'] }}">
                <label>Date <input type="date" name="count_date" value="{{ old('count_date', date('Y-m-d')) }}" required class="rounded border-gray-300"></label>
                <label>Responsibility center code <input name="responsibility_center_code" value="{{ old('responsibility_center_code') }}" required class="rounded border-gray-300"></label>
                <label>Counted by <select name="counted_by" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}" @selected(old('counted_by') == $employee->id)>{{ $employee->name }}</option>@endforeach</select></label>
                <p>Report discrepancies for investigation. Posting does not change custody or property status.</p>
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
                <x-primary-button>Post count</x-primary-button>
            </form>
            @endif
        @endif
    </div>
</x-app-layout>
