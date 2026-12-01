<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Enter or import a PO</h2></x-slot>
    <div class="mx-auto max-w-3xl space-y-6 px-4 py-8">
        @if ($errors->any())
            <div class="rounded bg-red-100 p-4 text-red-800" role="alert">
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <div class="rounded bg-white p-6 shadow">
            <h3 class="font-semibold">Manual entry</h3>
            <p class="my-2 text-sm text-gray-600">Enter the PO details and review them before confirmation.</p>
            <form method="POST" action="{{ route('purchase-orders.start') }}">
                @csrf <input type="hidden" name="source" value="manual">
                <x-primary-button>Start manual PO</x-primary-button>
            </form>
        </div>
        <div class="rounded bg-white p-6 shadow">
            <h3 class="font-semibold">Upload a PO spreadsheet</h3>
            <p class="my-2 text-sm text-gray-600">Use the documented Appendix 61 cell layout. XLS, XLSX and CSV files up to 2 MB are accepted.</p>
            <a class="text-sm text-indigo-700" href="{{ route('purchase-orders.template') }}">Download example CSV template</a>
            <form class="mt-4 space-y-4" method="POST" enctype="multipart/form-data" action="{{ route('purchase-orders.start') }}">
                @csrf <input type="hidden" name="source" value="upload">
                <input type="file" name="file" accept=".xls,.xlsx,.csv" required>
                <x-primary-button>Upload and preview</x-primary-button>
            </form>
        </div>
    </div>
</x-app-layout>
