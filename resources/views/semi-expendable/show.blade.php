<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Property card: {{ $record->property_number }}</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        <div class="rounded bg-white p-4 shadow">
            <a class="inline-block rounded bg-gray-700 px-3 py-2 text-white" href="{{ route('property-labels.pdf', ['record_id' => $record->id]) }}">Print QR Label</a>
            <p>{{ $record->item->name }} | {{ $record->classification }} | {{ $record->status }}</p>
            <p>Fund: {{ $record->fund->name }} ({{ $record->fund->fund_cluster }})</p>
            <p>Acquired: {{ $record->acquisition_date->format('Y-m-d') }} | Cost: {{ $record->acquisition_cost }}</p>
            @if ($record->iarItem)<p>IAR: <a class="text-indigo-700" href="{{ route('iars.show', $record->iarItem->iar) }}">{{ $record->iarItem->iar->document->document_number }}</a></p>@endif
            <h3 class="mt-4 font-semibold">Custody history</h3>
            <table class="mt-2 w-full text-left text-sm"><thead><tr><th>Date</th><th>Accountable officer</th><th>Office</th><th>Document</th></tr></thead><tbody>
                @foreach ($record->assignments->sortBy('id') as $assignment)<tr class="border-t"><td>{{ $assignment->assigned_at->format('Y-m-d') }}</td><td>{{ $assignment->employee->name }} @if ($assignment->custody_state === 'ended')(operational custody ended)@endif</td><td>{{ $assignment->office->name }}</td><td>{{ $assignment->document->document_number }}</td></tr>@endforeach
            </tbody></table>
        </div>
    </div>
</x-app-layout>
