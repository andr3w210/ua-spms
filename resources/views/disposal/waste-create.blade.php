<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Prepare WMR</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">@include('disposal.partials.messages')
        <form method="POST" action="{{ route('disposal.waste.store') }}" class="space-y-4 rounded bg-white p-4 shadow" x-data="{ items: {{ Js::from(old('items', [['item_id' => '', 'quantity' => '', 'reason' => '']])) }} }">@csrf
            <p class="text-sm">Only unserviceable supplies still in inventory are supported. Previously issued waste is not deducted again.</p>
            <label class="block">Document date <input type="date" name="document_date" value="{{ old('document_date') }}" required class="rounded border-gray-300"></label>
            <label class="block">Fund <select name="fund_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($funds as $fund)<option value="{{ $fund->id }}" @selected(old('fund_id') == $fund->id)>{{ $fund->name }}</option>@endforeach</select></label>
            <label class="block">Office <select name="office_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($offices as $office)<option value="{{ $office->id }}" @selected(old('office_id') == $office->id)>{{ $office->name }}</option>@endforeach</select></label>
            <label class="block">Responsibility center <input name="responsibility_center_code" value="{{ old('responsibility_center_code') }}" required class="rounded border-gray-300"></label>
            <fieldset><legend class="font-semibold">Unserviceable stock</legend>
                <template x-for="(line, index) in items" :key="index"><div class="my-2 space-y-2 border p-3">
                    <label>Item <select :name="`items[${index}][item_id]`" x-model="line.item_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($items as $item)<option value="{{ $item->id }}">{{ $item->stock_number }} - {{ $item->name }}</option>@endforeach</select></label>
                    <label>Quantity <input type="number" min="0.001" step="0.001" :name="`items[${index}][quantity]`" x-model="line.quantity" required class="rounded border-gray-300"></label>
                    <label>Reason <input :name="`items[${index}][reason]`" x-model="line.reason" required class="rounded border-gray-300"></label>
                    <button type="button" class="text-red-700" @click="items.splice(index, 1)" x-show="items.length > 1">Remove</button>
                </div></template>
                <button type="button" class="text-indigo-700" @click="items.push({item_id: '', quantity: '', reason: ''})">Add item</button>
            </fieldset><x-primary-button>Prepare WMR</x-primary-button>
        </form>
    </div>
</x-app-layout>
