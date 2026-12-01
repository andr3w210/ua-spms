<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Create IAR from a purchase order</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if ($errors->any())<div class="rounded bg-red-100 p-4" role="alert"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="GET" action="{{ route('iars.create') }}" class="flex flex-wrap gap-3 rounded bg-white p-4">
            <label for="po">Purchase order</label>
            <select id="po" name="purchase_order" class="rounded border-gray-300"><option value="">Select PO</option>@foreach ($orders as $option)<option value="{{ $option->id }}" @selected($order?->id === $option->id)>{{ $option->po_number }}</option>@endforeach</select>
            <button class="rounded bg-indigo-700 px-3 py-1 text-white">Show pending lines</button>
        </form>
        @if ($order)
            @if ($pending->isEmpty())
                <p>No pending lines for this PO.</p>
            @else
                <form method="POST" action="{{ route('iars.store') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="purchase_order_id" value="{{ $order->id }}">
                    <div class="grid gap-3 rounded bg-white p-4 md:grid-cols-2">
                        <label>Delivery/IAR date <input type="date" name="document_date" value="{{ old('document_date', date('Y-m-d')) }}" required class="block w-full rounded border-gray-300"></label>
                        <label>Responsible office <select name="office_id" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($offices as $office)<option value="{{ $office->id }}" @selected(old('office_id') == $office->id)>{{ $office->name }}</option>@endforeach</select></label>
                        <label>Responsibility center code <input name="responsibility_center_code" value="{{ old('responsibility_center_code') }}" required class="block w-full rounded border-gray-300"></label>
                        <label>Invoice number <input name="invoice_number" value="{{ old('invoice_number') }}" class="block w-full rounded border-gray-300"></label>
                        <label>Invoice date <input type="date" name="invoice_date" value="{{ old('invoice_date') }}" class="block w-full rounded border-gray-300"></label>
                        @foreach (['inspector_id' => 'Inspector', 'receiver_id' => 'Receiving officer'] as $name => $label)
                            <label>{{ $label }} <select name="{{ $name }}" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}" @selected(old($name) == $employee->id)>{{ $employee->name }}</option>@endforeach</select></label>
                        @endforeach
                    </div>
                    <p class="text-sm">Enter delivered quantities only. Property receipts are recorded, but property records will be created in Stages 5 and 6.</p>
                    @foreach ($pending as $line)
                        <div class="rounded bg-white p-4">
                            <p class="font-semibold">{{ $line->description }} ({{ $line->unit->name }})</p>
                            <p class="text-sm">Pending: {{ bcsub($line->quantity, $line->quantity_received, 3) }}; classification: {{ $line->classification->value }}</p>
                            <input type="hidden" name="items[{{ $line->id }}][purchase_order_item_id]" value="{{ $line->id }}">
                            <div class="mt-2 grid gap-3 md:grid-cols-3">
                                <label>Delivered quantity <input name="items[{{ $line->id }}][quantity]" value="{{ old('items.'.$line->id.'.quantity') }}" class="block w-full rounded border-gray-300"></label>
                                @if ($line->item_id)
                                    <p>Linked item: {{ $line->item->stock_number ?? 'Unavailable' }}</p>
                                @else
                                    <label>Existing compatible item <select name="items[{{ $line->id }}][item_id]" class="block w-full rounded border-gray-300"><option value="">Create from PO line</option>@foreach ($items as $item)@if ($item->unit_id == $line->unit_id && $item->category_id == $line->category_id && $item->chart_of_account_id == $line->chart_of_account_id)<option value="{{ $item->id }}" @selected(old('items.'.$line->id.'.item_id') == $item->id)>{{ $item->stock_number }} - {{ $item->name }}</option>@endif @endforeach</select></label>
                                    <label>New stock number <input name="items[{{ $line->id }}][new_stock_number]" value="{{ old('items.'.$line->id.'.new_stock_number') }}" class="block w-full rounded border-gray-300"></label>
                                @endif
                            </div>
                        </div>
                    @endforeach
                    <x-primary-button>Create draft</x-primary-button>
                </form>
            @endif
        @endif
    </div>
</x-app-layout>
