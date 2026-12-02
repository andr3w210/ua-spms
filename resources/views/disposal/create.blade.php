<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Prepare IIRUP</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">@include('disposal.partials.messages')
        <form method="POST" action="{{ route('disposal.iirup.store') }}" class="space-y-4 rounded bg-white p-4 shadow" x-data="{ items: {{ Js::from(old('items', [['property_record_id' => '', 'condition' => '', 'appraised_value' => '', 'remarks' => '']])) }} }">@csrf
            <p class="text-sm">Select property in the same office and fund. Final approval records disposal; provide evidence of the completed disposal method.</p>
            <label class="block">Report date <input type="date" name="document_date" value="{{ old('document_date') }}" required class="rounded border-gray-300"></label>
            <label class="block">Disposal mode <select name="mode" required class="rounded border-gray-300">@foreach (['sale' => 'Sale', 'transfer_without_cost' => 'Transfer without cost', 'destruction' => 'Destruction', 'others' => 'Others'] as $value => $label)<option value="{{ $value }}" @selected(old('mode') === $value)>{{ $label }}</option>@endforeach</select></label>
            <label class="block">Disposal evidence / method details <textarea name="mode_details" required class="block w-full rounded border-gray-300">{{ old('mode_details') }}</textarea></label>
            <fieldset><legend class="font-semibold">Property items</legend>
                <template x-for="(line, index) in items" :key="index"><div class="my-2 space-y-2 border p-3">
                    <label class="block">Property <select :name="`items[${index}][property_record_id]`" x-model="line.property_record_id" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($records as $record)<option value="{{ $record->id }}">{{ $record->property_number }} - {{ $record->item->name }} ({{ $record->status }})</option>@endforeach</select></label>
                    <label>Condition <input :name="`items[${index}][condition]`" x-model="line.condition" required class="rounded border-gray-300"></label>
                    <label>Appraised value <input type="number" step="0.01" min="0" :name="`items[${index}][appraised_value]`" x-model="line.appraised_value" required class="rounded border-gray-300"></label>
                    <label>Remarks <input :name="`items[${index}][remarks]`" x-model="line.remarks" class="rounded border-gray-300"></label>
                    <button type="button" class="text-red-700" @click="items.splice(index, 1)" x-show="items.length > 1">Remove</button>
                </div></template>
                <button type="button" class="text-indigo-700" @click="items.push({property_record_id: '', condition: '', appraised_value: '', remarks: ''})">Add item</button>
            </fieldset>
            <fieldset><legend class="font-semibold">Inspection committee (at least two members)</legend>
                <div class="max-h-48 overflow-y-auto">@foreach ($employees as $employee)<label class="block"><input type="checkbox" name="committee[]" value="{{ $employee->id }}" @checked(in_array($employee->id, old('committee', [])))> {{ $employee->name }}</label>@endforeach</div>
            </fieldset>
            <label class="block">Committee findings <textarea name="findings" required class="block w-full rounded border-gray-300">{{ old('findings') }}</textarea></label>
            <label class="block">Remarks <textarea name="remarks" class="block w-full rounded border-gray-300">{{ old('remarks') }}</textarea></label>
            <x-primary-button>Prepare IIRUP</x-primary-button>
        </form>
    </div>
</x-app-layout>
