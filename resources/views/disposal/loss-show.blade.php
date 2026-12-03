<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">RLSDDP {{ $report->document->document_number }}</h2></x-slot>
    <div class="mx-auto max-w-4xl space-y-4 p-6">@include('disposal.partials.messages')
        <div class="space-y-2 rounded bg-white p-4 shadow">
            <a class="inline-block rounded bg-indigo-700 px-3 py-2 text-white" href="{{ route('disposal.loss.pdf', $report) }}">Print PDF</a>
            <p>Status: {{ $report->document->status }} @if ($report->document->reversals->isNotEmpty()) (reversed) @endif</p>
            <p>Property: {{ $report->propertyRecord->property_number }} - {{ $report->propertyRecord->item->name }}</p>
            <p>Accountable officer: {{ $report->assignment->employee->name }} | Incident: {{ $report->incident_type }}</p>
            <p>Circumstances: {{ $report->circumstances }}</p><p>Evidence: {{ $report->evidence_reference }}</p>
            <p>Accountability: @if ($report->activeRelief) external relief recorded: {{ $report->activeRelief->authority_reference }} ({{ $report->activeRelief->document->document_number }}) @else no legal relief recorded @endif</p>
            @foreach ($report->document->signatories as $signatory)<p>{{ $signatory->role }}: {{ $signatory->name }}</p>@endforeach
            @can('create', \App\Models\Disposal::class)
                @if ($report->document->status === 'draft')<form method="POST" action="{{ route('disposal.loss.submit', $report) }}">@csrf<x-primary-button>Submit</x-primary-button></form>@endif
            @endcan
            @can('approve', \App\Models\Disposal::class)
                @if ($report->document->status === 'submitted')<form method="POST" action="{{ route('disposal.loss.approve', $report) }}" class="space-y-2">@csrf<label>Approval date <input type="date" name="approved_on" required class="rounded border-gray-300"></label><x-primary-button>Approve report</x-primary-button></form>@endif
            @endcan
            @if ($report->document->status === 'posted' && $report->document->reversals->isEmpty())
                @can('recordRelief', \App\Models\Disposal::class)
                    @if (! $report->activeRelief && in_array($report->incident_type, ['lost', 'stolen', 'destroyed']))
                        <form method="POST" action="{{ route('disposal.loss.relief', $report) }}" class="space-y-2 border-t pt-3">@csrf
                            <p>Record existing external authority; this does not itself grant legal relief.</p>
                            <label>Date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                            <label>Authority reference <input name="authority_reference" required class="rounded border-gray-300"></label>
                            <label>Remarks <input name="remarks" class="rounded border-gray-300"></label>
                            <x-primary-button>Record relief</x-primary-button>
                        </form>
                    @endif
                    @if ($report->activeRelief)<form method="POST" action="{{ route('disposal.loss.relief.reverse', $report) }}" class="space-y-2 border-t pt-3">@csrf
                        <label>Date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                        <label>Reason <input name="reason" required class="rounded border-gray-300"></label><x-primary-button>Reverse relief record</x-primary-button>
                    </form>@endif
                @endcan
                @can('reverse', \App\Models\Disposal::class)
                    @if (! $report->activeRelief)<form method="POST" action="{{ route('disposal.loss.reverse', $report) }}" class="space-y-2 border-t pt-3">@csrf
                        <label>Date <input type="date" name="document_date" required class="rounded border-gray-300"></label>
                        <label>Reason <input name="reason" required class="rounded border-gray-300"></label><x-primary-button>Reverse report</x-primary-button>
                    </form>@endif
                @endcan
            @endif
        </div>
    </div>
</x-app-layout>
