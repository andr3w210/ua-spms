<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Create physical inventory count</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if ($errors->any())<div class="rounded bg-red-100 p-4" role="alert"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @php($oldItems = old('items'))
        @php($lines = is_array($oldItems) ? array_values(array_filter($oldItems, 'is_array')) : [])
        <form method="POST" action="{{ route('physical-counts.store') }}" class="space-y-4" x-data="{items: @js($lines ?: [['item_id' => '', 'counted_quantity' => '', 'adjustment_unit_cost' => '', 'valuation_basis' => '']])}">
            @csrf
            <div class="grid gap-3 rounded bg-white p-4 md:grid-cols-2">
                <label>Count date <input type="date" name="count_date" value="{{ old('count_date', date('Y-m-d')) }}" required class="block w-full rounded border-gray-300"></label>
                <label>Fund <select name="fund_id" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($funds as $fund)<option value="{{ $fund->id }}" @selected(old('fund_id') == $fund->id)>{{ $fund->name }} ({{ $fund->fund_cluster }})</option>@endforeach</select></label>
                <label>Office <select name="office_id" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($offices as $office)<option value="{{ $office->id }}" @selected(old('office_id') == $office->id)>{{ $office->name }}</option>@endforeach</select></label>
                <label>Responsibility center code <input name="responsibility_center_code" value="{{ old('responsibility_center_code') }}" required class="block w-full rounded border-gray-300"></label>
                @foreach (['counted_by' => 'Counted by', 'approved_by' => 'Approved by'] as $name => $label)
                    <label>{{ $label }} <select name="{{ $name }}" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}" @selected(old($name) == $employee->id)>{{ $employee->name }}</option>@endforeach</select></label>
                @endforeach
                <label>Remarks <input name="remarks" value="{{ old('remarks') }}" class="block w-full rounded border-gray-300"></label>
            </div>
            <p class="text-sm">For a surplus, enter a documented unit cost and valuation basis. A count must be repeated if stock changes before approval.</p>
            <template x-for="(line, index) in items" :key="index">
                <div class="grid gap-3 rounded bg-white p-4 md:grid-cols-2">
                    <label>Item <select :name="`items[${index}][item_id]`" x-model="line.item_id" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($items as $item)<option value="{{ $item->id }}">{{ $item->stock_number }} - {{ $item->name }} ({{ $item->unit->name }})</option>@endforeach</select></label>
                    <label>Counted quantity <input :name="`items[${index}][counted_quantity]`" x-model="line.counted_quantity" required class="block w-full rounded border-gray-300"></label>
                    <label>Surplus unit cost <input :name="`items[${index}][adjustment_unit_cost]`" x-model="line.adjustment_unit_cost" class="block w-full rounded border-gray-300"></label>
                    <label>Surplus valuation basis <input :name="`items[${index}][valuation_basis]`" x-model="line.valuation_basis" class="block w-full rounded border-gray-300"></label>
                    <button type="button" class="text-left text-red-700" x-show="items.length > 1" @click="items.splice(index, 1)">Remove</button>
                </div>
            </template>
            <button type="button" class="rounded border border-indigo-700 px-3 py-2 text-indigo-700" @click="items.push({item_id:'', counted_quantity:'', adjustment_unit_cost:'', valuation_basis:''})">Add line</button>
            <x-primary-button>Create draft</x-primary-button>
        </form>
    </div>
</x-app-layout>
