<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Property QR labels</h2></x-slot>
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <p>Choose one property or filter a batch. Label dimensions are controlled in Settings.</p>
        <form method="GET" action="{{ route('property-labels.pdf') }}" class="flex flex-wrap gap-4 rounded bg-white p-5 shadow">
            <label>Class <select name="classification" class="rounded border-gray-300"><option value="">All property</option><option value="ppe">PPE</option><option value="semi">Semi-expendable</option><option value="semi_expendable_low">Low-value semi-expendable</option><option value="semi_expendable_high">High-value semi-expendable</option></select></label>
            <label>Fund <select name="fund_id" class="rounded border-gray-300"><option value="">All funds</option>@foreach ($funds as $fund)<option value="{{ $fund->id }}">{{ $fund->name }}</option>@endforeach</select></label>
            <label>Office <select name="office_id" class="rounded border-gray-300"><option value="">All offices</option>@foreach ($offices as $office)<option value="{{ $office->id }}">{{ $office->name }}</option>@endforeach</select></label>
            <x-primary-button>Print filtered label batch</x-primary-button>
        </form>
    </div>
</x-app-layout>
