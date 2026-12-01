<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Purchase orders</h2></x-slot>
    <div class="mx-auto max-w-7xl px-4 py-8">
        @if (session('status')) <p class="mb-4 rounded bg-green-100 p-3" role="status">{{ session('status') }}</p> @endif
        @can('create', \App\Models\PurchaseOrder::class)
            <a class="mb-4 inline-block rounded bg-indigo-700 px-4 py-2 text-white" href="{{ route('purchase-orders.create') }}">Enter or import PO</a>
        @endcan
        <div class="overflow-x-auto rounded bg-white shadow">
            <table class="w-full text-left text-sm">
                <thead><tr><th class="p-3">PO number</th><th class="p-3">Date</th><th class="p-3">Supplier</th><th class="p-3">Fund</th><th class="p-3">Status</th></tr></thead>
                <tbody class="divide-y">
                    @forelse ($orders as $order)
                        <tr><td class="p-3"><a class="text-indigo-700" href="{{ route('purchase-orders.show', $order) }}">{{ $order->po_number }}</a></td><td class="p-3">{{ $order->po_date->format('Y-m-d') }}</td><td class="p-3">{{ $order->supplier->name }}</td><td class="p-3">{{ $order->fund->name }}</td><td class="p-3">{{ str_replace('_', ' ', $order->status->value) }}</td></tr>
                    @empty
                        <tr><td class="p-3" colspan="5">No purchase orders found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    </div>
</x-app-layout>
