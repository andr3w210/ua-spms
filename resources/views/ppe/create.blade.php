<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Post {{ $type }}</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if ($errors->any())<div class="rounded bg-red-100 p-4" role="alert"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('ppe.documents.store') }}" class="space-y-4">
            @csrf <input type="hidden" name="type" value="{{ $type }}">
            <div class="grid gap-3 rounded bg-white p-4 md:grid-cols-2">
                <label>Date <input type="date" name="document_date" value="{{ old('document_date', date('Y-m-d')) }}" required class="block w-full rounded border-gray-300"></label>
                <label>Fund <select name="fund_id" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($funds as $fund)<option value="{{ $fund->id }}" @selected(old('fund_id') == $fund->id)>{{ $fund->name }}</option>@endforeach</select></label>
                <label>{{ $type === 'PTR' ? 'Destination office' : 'Responsible office' }} <select name="office_id" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($offices as $office)<option value="{{ $office->id }}" @selected(old('office_id') == $office->id)>{{ $office->name }}</option>@endforeach</select></label>
                <label>Responsibility center code <input name="responsibility_center_code" value="{{ old('responsibility_center_code') }}" required class="block w-full rounded border-gray-300"></label>
                @foreach (['issued_by' => 'Current custodian / issued by', 'received_by' => 'New custodian / received by'] as $name => $label)
                    <label>{{ $label }} <select name="{{ $name }}" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}" @selected(old($name) == $employee->id)>{{ $employee->name }}</option>@endforeach</select></label>
                @endforeach
            </div>
            <div class="rounded bg-white p-4"><h3 class="font-semibold">Select items</h3>
                @forelse ($records as $record)<label class="block"><input type="checkbox" name="records[]" value="{{ $record->id }}" @checked(is_array(old('records')) && in_array($record->id, old('records')))>{{ $record->property_number }} - {{ $record->item->name }} | {{ $record->fund->name }} | {{ $record->currentAssignment?->employee?->name ?? 'Missing custody' }}</label>@empty<p>No eligible items.</p>@endforelse
            </div>
            <x-primary-button>Post {{ $type }}</x-primary-button>
        </form>
    </div>
</x-app-layout>
