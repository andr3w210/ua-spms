<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">PO {{ $order->po_number }}</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-8">
        <div class="rounded bg-white p-5 shadow">
            <p>Date: {{ $order->po_date->format('Y-m-d') }}</p>
            <p>Supplier: {{ $order->supplier->name }}</p>
            <p>Fund: {{ $order->fund->name }} ({{ $order->document->fund_cluster }})</p>
            <p>Responsible center: {{ $order->document->responsibility_center_code }}</p>
            <p>Mode of procurement: {{ $order->mode_of_procurement }}</p>
            <p>Delivery: {{ $order->delivery_place }} {{ $order->delivery_date?->format('Y-m-d') }}</p>
            <p>Authorized official: {{ $order->document->signatories->first()?->name }}</p>
            @if ($order->import)<p>Original file: <a class="text-indigo-700" href="{{ route('purchase-orders.original', $order) }}">{{ $order->import->original_name }}</a> (SHA-256: {{ $order->import->sha256 }})</p>@endif
        </div>
        <div class="overflow-x-auto rounded bg-white shadow">
            <table class="w-full text-left text-sm">
                <thead><tr>@foreach (['Line', 'Description', 'Unit', 'Quantity', 'Unit cost', 'Total', 'Category', 'UACS', 'Classification'] as $label)<th class="p-3">{{ $label }}</th>@endforeach</tr></thead>
                <tbody class="divide-y">
                    @foreach ($order->items as $line)
                        <tr>
                            <td class="p-3">{{ $line->line_number }}</td><td class="p-3">{{ $line->description }}</td><td class="p-3">{{ $line->unit->name }}</td>
                            <td class="p-3">{{ $line->quantity }}</td><td class="p-3">{{ $line->unit_cost }}</td><td class="p-3">{{ $line->total }}</td>
                            <td class="p-3">{{ $line->category->name }}</td><td class="p-3">{{ $line->chartOfAccount->code }}</td>
                            <td class="p-3">{{ str_replace('_', ' ', $line->classification->value) }}{{ $line->classification_overridden ? ' (override)' : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <a class="text-indigo-700" href="{{ route('purchase-orders.index') }}">Back to purchase orders</a>
    </div>
</x-app-layout>
