<aside class="w-full shrink-0 bg-slate-800 text-white md:min-h-screen md:w-64" aria-label="Main navigation">
    <div class="px-5 py-5">
        <p class="text-lg font-semibold">UA SPMS</p>
        <p class="mt-1 text-xs text-slate-300">Supply and Property Management</p>
    </div>
    <nav class="space-y-1 px-3 pb-5 text-sm">
        <a href="{{ route('dashboard') }}" class="block rounded px-3 py-2 hover:bg-slate-700">Dashboard</a>
        @hasanyrole('Admin|Supply Officer|Property Custodian|Accounting Staff|Requesting Officer|Department Head/Requesting Officer|Auditor|Approving Authority')
            <a class="block rounded px-3 py-2 hover:bg-slate-700" href="{{ route('purchase-orders.index') }}">Purchase orders</a>
            <p class="px-3 pt-3 text-xs font-semibold uppercase text-slate-400">Supplies and materials</p>
            <a class="block rounded px-3 py-2 hover:bg-slate-700" href="{{ route('iars.index') }}">IAR receiving</a>
            @can('create', \App\Models\Iar::class)<a class="block rounded px-6 py-1 hover:bg-slate-700" href="{{ route('iars.create') }}">Create IAR</a>@endcan
            <a class="block rounded px-3 py-2 hover:bg-slate-700" href="{{ route('ris.index') }}">RIS issuance</a>
            @can('create', \App\Models\Ris::class)<a class="block rounded px-6 py-1 hover:bg-slate-700" href="{{ route('ris.create') }}">Create RIS</a>@endcan
            <a class="block rounded px-3 py-2 hover:bg-slate-700" href="{{ route('reports.stock-card') }}">Stock Card</a>
            <a class="block rounded px-3 py-2 hover:bg-slate-700" href="{{ route('reports.supplies-ledger') }}">Supplies Ledger Card</a>
            <a class="block rounded px-3 py-2 hover:bg-slate-700" href="{{ route('reports.rsmi') }}">RSMI</a>
            <a class="block rounded px-3 py-2 hover:bg-slate-700" href="{{ route('physical-counts.index') }}">RPCI</a>
        @endhasanyrole
        @hasanyrole('Admin|Supply Officer|Property Custodian|Accounting Staff|Requesting Officer|Department Head/Requesting Officer|Auditor|Approving Authority')
            <a class="block rounded px-3 py-2 hover:bg-slate-700" href="{{ route('semi-expendable.index') }}">Semi-expendable property</a>
            <a class="block rounded px-3 py-2 hover:bg-slate-700" href="{{ route('ppe.index') }}">Property, plant and equipment</a>
            <a class="block rounded px-6 py-1 hover:bg-slate-700" href="{{ route('ppe.depreciation.schedule') }}">Depreciation schedule</a>
        @endhasanyrole
        @hasanyrole('Admin|Property Custodian|Accounting Staff|Requesting Officer|Department Head/Requesting Officer|Auditor|Approving Authority')
            <span class="block px-3 py-2 text-slate-400">Disposal <span class="text-xs">(planned)</span></span>
        @endhasanyrole
        @hasanyrole('Admin|Supply Officer|Property Custodian|Accounting Staff|Auditor')
            <span class="block px-3 py-2 text-slate-400">Reports <span class="text-xs">(planned)</span></span>
        @endhasanyrole
        @hasanyrole('Admin|Supply Officer|Property Custodian|Accounting Staff|Requesting Officer|Department Head/Requesting Officer|Auditor|Approving Authority')
            <p class="px-3 pt-3 text-xs font-semibold uppercase text-slate-400">Master data</p>
            @foreach (\App\Support\MasterData::types() as $key => $master)
                <a class="block rounded px-3 py-2 hover:bg-slate-700" href="{{ route('master-data.index', ['type' => $key]) }}">{{ $master['label'] }}</a>
            @endforeach
        @endhasanyrole
        @hasanyrole('Admin|Auditor')
            <span class="block px-3 py-2 text-slate-400">Audit trail <span class="text-xs">(planned)</span></span>
        @endhasanyrole
        @role('Admin')
            <a class="block rounded px-3 py-2 hover:bg-slate-700" href="{{ route('settings.edit') }}">Settings</a>
            <span class="block px-3 py-2 text-slate-400">Users and roles <span class="text-xs">(planned)</span></span>
        @endrole
    </nav>
</aside>
