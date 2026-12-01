<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Create RIS</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if ($errors->any())<div class="rounded bg-red-100 p-4" role="alert"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @php($oldItems = old('items'))
        @php($lines = is_array($oldItems) ? array_values(array_filter($oldItems, 'is_array')) : [])
        <form method="POST" action="{{ route('ris.store') }}" class="space-y-4" x-data="{items: @js($lines ?: [['item_id' => '', 'quantity_requested' => '']])}">
            @csrf
            <div class="grid gap-3 rounded bg-white p-4 md:grid-cols-2">
                <label>Date <input type="date" name="document_date" value="{{ old('document_date', date('Y-m-d')) }}" required class="block w-full rounded border-gray-300"></label>
                <label>Fund <select name="fund_id" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($funds as $fund)<option value="{{ $fund->id }}" @selected(old('fund_id') == $fund->id)>{{ $fund->name }} ({{ $fund->fund_cluster }})</option>@endforeach</select></label>
                <label>Requesting office <select name="office_id" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($offices as $office)<option value="{{ $office->id }}" @selected(old('office_id') == $office->id)>{{ $office->name }}</option>@endforeach</select></label>
                <label>Responsibility center code <input name="responsibility_center_code" value="{{ old('responsibility_center_code') }}" required class="block w-full rounded border-gray-300"></label>
                <label>Purpose <input name="purpose" value="{{ old('purpose') }}" required class="block w-full rounded border-gray-300"></label>
                @foreach (['requested_by' => 'Requested by', 'approved_by' => 'Approved by', 'issued_by' => 'Issued by', 'received_by' => 'Received by'] as $name => $label)
                    <label>{{ $label }} <select name="{{ $name }}" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}" @selected(old($name) == $employee->id)>{{ $employee->name }}</option>@endforeach</select></label>
                @endforeach
            </div>
            <template x-for="(line, index) in items" :key="index">
                <div class="flex flex-wrap gap-3 rounded bg-white p-4">
                    <label>Item <select :name="`items[${index}][item_id]`" x-model="line.item_id" required class="block rounded border-gray-300"><option value="">Select</option>@foreach ($items as $item)<option value="{{ $item->id }}">{{ $item->stock_number }} - {{ $item->name }} ({{ $item->unit->name }})</option>@endforeach</select></label>
                    <label>Quantity requested <input :name="`items[${index}][quantity_requested]`" x-model="line.quantity_requested" required class="block rounded border-gray-300"></label>
                    <button type="button" class="text-red-700" x-show="items.length > 1" @click="items.splice(index, 1)">Remove</button>
                </div>
            </template>
            <button type="button" class="rounded border border-indigo-700 px-3 py-2 text-indigo-700" @click="items.push({item_id:'', quantity_requested:''})">Add line</button>
            <x-primary-button>Create draft</x-primary-button>
        </form>
    </div>
</x-app-layout>
