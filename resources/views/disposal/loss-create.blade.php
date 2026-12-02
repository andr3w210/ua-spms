<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Prepare RLSDDP</h2></x-slot>
    <div class="mx-auto max-w-4xl space-y-4 p-6">@include('disposal.partials.messages')
        <form method="POST" action="{{ route('disposal.loss.store') }}" class="space-y-4 rounded bg-white p-4 shadow">@csrf
            <p class="text-sm">Loss approval ends operational custody only; legal accountability remains pending documented relief. Damaged property stays in custody.</p>
            <label class="block">Property <select name="property_record_id" required class="block w-full rounded border-gray-300"><option value="">Select</option>@foreach ($records as $record)<option value="{{ $record->id }}" @selected(old('property_record_id') == $record->id)>{{ $record->property_number }} - {{ $record->item->name }} ({{ $record->status }})</option>@endforeach</select></label>
            <label class="block">Report date <input type="date" name="document_date" value="{{ old('document_date') }}" required class="rounded border-gray-300"></label>
            <label class="block">Incident <select name="incident_type" required class="rounded border-gray-300">@foreach (['lost', 'stolen', 'damaged', 'destroyed'] as $type)<option value="{{ $type }}" @selected(old('incident_type') === $type)>{{ ucfirst($type) }}</option>@endforeach</select></label>
            <label class="block">Circumstances <textarea name="circumstances" required maxlength="5000" class="block w-full rounded border-gray-300">{{ old('circumstances') }}</textarea></label>
            <label class="block">Police report or affidavit reference <input name="evidence_reference" value="{{ old('evidence_reference') }}" required maxlength="255" class="block w-full rounded border-gray-300"></label>
            <x-primary-button>Prepare report</x-primary-button>
        </form>
    </div>
</x-app-layout>
