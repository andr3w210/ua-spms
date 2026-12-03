<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Semi-expendable issuance and return registry</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        <form method="GET" class="space-y-3 rounded bg-white p-4">
            <label>Fund <select name="fund_id" class="rounded border-gray-300"><option value="">All</option>@foreach ($funds as $fund)<option value="{{ $fund->id }}" @selected(($filters['fund_id'] ?? '') == $fund->id)>{{ $fund->name }}</option>@endforeach</select></label>
            <label>Document office <select name="office_id" class="rounded border-gray-300"><option value="">All</option>@foreach ($offices as $office)<option value="{{ $office->id }}" @selected(($filters['office_id'] ?? '') == $office->id)>{{ $office->name }}</option>@endforeach</select></label>
            <label>From <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="rounded border-gray-300"></label>
            <label>To <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="rounded border-gray-300"></label>
            <x-primary-button>Filter</x-primary-button>
        </form>
        <a class="inline-block rounded bg-indigo-700 px-3 py-2 text-white" href="{{ route('semi-expendable.registry.pdf', request()->query()) }}">Print RegSPI PDF</a>
        <a class="inline-block rounded bg-green-700 px-3 py-2 text-white" href="{{ route('semi-expendable.registry.excel', request()->query()) }}">Export RegSPI Excel</a>
        <a class="inline-block rounded bg-gray-700 px-3 py-2 text-white" href="{{ route('property-labels.pdf', ['classification' => 'semi', ...request()->only(['fund_id', 'office_id'])]) }}">Print label batch</a>
        @if ($errors->any())<div class="rounded bg-red-100 p-4" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <div class="overflow-x-auto rounded bg-white p-4 shadow"><table class="w-full text-left text-sm"><thead><tr><th>Date</th><th>Document</th><th>Property</th><th>Item</th><th>Issued by / authorized by</th><th>New custodian</th></tr></thead><tbody>
            @forelse ($lines as $line)<tr class="border-t"><td>{{ $line->document->document_date->format('Y-m-d') }}</td><td><a class="text-indigo-700" href="{{ route('semi-expendable.documents.show', $line->document) }}">{{ $line->document->document_number }}</a>@if ($line->document->reversedDocument) (reverses {{ $line->document->reversedDocument->document_number }})@endif</td><td>{{ $line->propertyRecord->property_number }}</td><td>{{ $line->propertyRecord->item->name }}</td><td>{{ ($line->document->signatories->firstWhere('role', 'issued_by') ?? $line->document->signatories->firstWhere('role', 'authorized_by'))?->name }}</td><td>{{ $line->propertyRecord->assignments->firstWhere('document_id', $line->document_id)?->employee?->name }}</td></tr>@empty<tr><td colspan="6">No issuance or return records.</td></tr>@endforelse
        </tbody></table><div class="mt-4">{{ $lines->links() }}</div></div>
    </div>
</x-app-layout>
