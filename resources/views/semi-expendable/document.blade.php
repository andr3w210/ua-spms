<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">{{ $document->document_number }}</h2></x-slot>
    <div class="mx-auto max-w-7xl p-6"><div class="rounded bg-white p-4 shadow">
        @if (session('status'))<p class="mb-3 rounded bg-green-100 p-3">{{ session('status') }}</p>@endif
        <x-supply-document-metadata :document="$document" />
        <a class="inline-block rounded bg-indigo-700 px-3 py-2 text-white" href="{{ route('semi-expendable.documents.pdf', $document) }}">Print PDF</a>
        <p>Date: {{ $document->document_date->format('Y-m-d') }}</p>
        @if ($document->reversedDocument)<p>Reverses {{ $document->reversedDocument->document_number }}: {{ $document->reversal_reason }}</p>@endif
        @foreach ($document->reversals as $reversal)<p>Reversed by <a class="text-indigo-700" href="{{ route('semi-expendable.documents.show', $reversal) }}">{{ $reversal->document_number }}</a></p>@endforeach
        @foreach ($document->signatories as $signatory)<p>{{ ucwords(str_replace('_', ' ', $signatory->role)) }}: {{ $signatory->name }}</p>@endforeach
        <ul class="mt-4">@foreach ($document->propertyDocumentItems as $line)<li><a class="text-indigo-700" href="{{ route('semi-expendable.show', $line->propertyRecord) }}">{{ $line->propertyRecord->property_number }}</a> - {{ $line->propertyRecord->item->name }}</li>@endforeach</ul>
    </div>
    @can('create', \App\Models\PhysicalCount::class)
        @if (in_array($document->type, ['ICS', 'RRSP']) && $document->status === 'posted' && $document->reversals->isEmpty())
            <form method="POST" action="{{ route('semi-expendable.documents.reverse', $document) }}" class="mt-4 space-y-3 rounded bg-white p-4">
                @csrf
                @if ($errors->any())<div class="rounded bg-red-100 p-3" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
                <h3 class="font-semibold">Reverse custody document</h3>
                <label>Date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                <label>Reason <input name="reason" required class="rounded border-gray-300"></label>
                <label>Authorized by <select name="signatory_id" required class="rounded border-gray-300"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label>
                <button class="rounded bg-red-700 px-3 py-2 text-white">Post reversal</button>
            </form>
        @endif
    @endcan
    </div>
</x-app-layout>
