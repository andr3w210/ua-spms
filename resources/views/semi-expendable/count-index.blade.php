<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">RPCSP physical counts</h2></x-slot>
    <div class="mx-auto max-w-7xl p-6">
        @can('create', \App\Models\PhysicalCount::class)<a class="text-indigo-700" href="{{ route('semi-expendable.counts.create') }}">New physical count</a>@endcan
        <div class="mt-4 rounded bg-white p-4 shadow"><table class="w-full text-left text-sm"><thead><tr><th>Document</th><th>Count date</th></tr></thead><tbody>
            @forelse ($counts as $count)<tr class="border-t"><td><a class="text-indigo-700" href="{{ route('semi-expendable.counts.show', $count) }}">{{ $count->document->document_number }}</a>@if ($count->document->reversals->isNotEmpty()) (reversed)@endif</td><td>{{ $count->count_date->format('Y-m-d') }}</td></tr>@empty<tr><td colspan="2">No counts recorded.</td></tr>@endforelse
        </tbody></table><div class="mt-4">{{ $counts->links() }}</div></div>
    </div>
</x-app-layout>
