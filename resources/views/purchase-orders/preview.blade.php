<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Review purchase order</h2></x-slot>
    <div class="mx-auto max-w-7xl px-4 py-8">
        @if ($errors->any())
            <div class="mb-4 rounded bg-red-100 p-4 text-red-800" role="alert">
                <p class="font-semibold">Please correct the following before confirming:</p>
                <ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @if ($previewErrors)
            <div class="mb-4 rounded bg-amber-100 p-4 text-amber-900" role="status">
                <p class="font-semibold">Issues detected in the uploaded file (correct below):</p>
                <ul class="list-inside list-disc">@foreach ($previewErrors as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <form method="POST" action="{{ route('purchase-orders.confirm') }}" class="space-y-6"
            x-data="{
                supplierId: @js((string) old('supplier_id', $values['supplier_id'] ?? '')),
                items: @js(array_values($lines)),
                mappings: @js($mappings),
                low: @js($settings['semi_expendable_low_value_max']),
                ppe: @js($settings['ppe_min']),
                cents(value) { const s = String(value ?? ''); if (!/^\d{1,12}(\.\d{1,2})?$/.test(s)) return null; const p = s.split('.'); return Number(p[0]) * 100 + Number((p[1] || '').padEnd(2, '0')); },
                estimate(line) { const kind = this.mappings[(line.category_id || '') + ':' + (line.chart_of_account_id || '')]; const cost = this.cents(line.unit_cost); if (!kind || cost === null) return 'Select mapping and enter unit cost'; if (kind === 'supply') return 'Supply'; return cost <= this.cents(this.low) ? 'Low-value semi-expendable' : (cost < this.cents(this.ppe) ? 'High-value semi-expendable' : 'PPE'); },
                add() { this.items.push({classification:'auto', unit_id:'', new_unit_name:'', new_unit_abbreviation:''}); }
            }">
            @csrf
            <input type="hidden" name="token" value="{{ $draft['token'] }}">
            <div class="grid gap-4 rounded bg-white p-6 shadow md:grid-cols-2">
                @foreach (['po_number' => 'PO number', 'po_date' => 'PO date (YYYY-MM-DD)', 'mode_of_procurement' => 'Mode of procurement', 'delivery_date' => 'Delivery date (YYYY-MM-DD)', 'delivery_place' => 'Delivery place', 'responsibility_center_code' => 'Responsibility center code'] as $name => $label)
                    <div><x-input-label :for="$name" :value="$label" /><x-text-input :id="$name" :name="$name" class="mt-1 w-full" :value="old($name, $values[$name] ?? '')" /></div>
                @endforeach
                <div>
                    <x-input-label for="supplier_id" value="Existing supplier" />
                    <select id="supplier_id" name="supplier_id" x-model="supplierId" class="mt-1 w-full rounded border-gray-300">
                        <option value="">Create new supplier below</option>
                        @foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }}</option>@endforeach
                    </select>
                </div>
                <div x-show="!supplierId">
                    <x-input-label for="new_supplier" value="New supplier name" />
                    <x-text-input id="new_supplier" name="new_supplier" class="mt-1 w-full" :value="old('new_supplier', $values['new_supplier'] ?? '')" x-bind:disabled="!!supplierId" />
                </div>
                <div><x-input-label for="fund_id" value="Fund" /><select id="fund_id" name="fund_id" class="mt-1 w-full rounded border-gray-300"><option value="">Select fund</option>@foreach ($funds as $fund)<option value="{{ $fund->id }}" @selected((string) old('fund_id', $values['fund_id'] ?? '') === (string) $fund->id)>{{ $fund->name }} ({{ $fund->fund_cluster }})</option>@endforeach</select></div>
                <div><x-input-label for="office_id" value="Responsible office" /><select id="office_id" name="office_id" class="mt-1 w-full rounded border-gray-300"><option value="">Select office</option>@foreach ($offices as $office)<option value="{{ $office->id }}" @selected((string) old('office_id') === (string) $office->id)>{{ $office->name }} - {{ $office->campus->name }}</option>@endforeach</select></div>
                <div><x-input-label for="signatory_id" value="Authorized official" /><select id="signatory_id" name="signatory_id" class="mt-1 w-full rounded border-gray-300"><option value="">Select employee</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}" @selected((string) old('signatory_id') === (string) $employee->id)>{{ $employee->name }} ({{ $employee->employee_number }})</option>@endforeach</select></div>
            </div>
            <p class="text-sm text-gray-600">Imported supplier and unit names not found in master data can be created on confirmation. PO rows remain editable; no business records are saved before confirmation. Classification overrides may conflict with COA thresholds and require review.</p>
            <template x-for="(line, index) in items" :key="index">
                <div class="space-y-3 rounded bg-white p-5 shadow">
                    <div class="flex justify-between"><h3 class="font-semibold">Line <span x-text="index + 1"></span><span x-show="line.source_row"> (source row <span x-text="line.source_row"></span>)</span></h3><button type="button" class="text-red-700" x-show="items.length > 1" @click="items.splice(index, 1)">Remove</button></div>
                    <div class="grid gap-3 md:grid-cols-3">
                        <label>Stock/property number <input class="mt-1 w-full rounded border-gray-300" :name="`items[${index}][source_stock_number]`" x-model="line.source_stock_number"></label>
                        <label>Description <input class="mt-1 w-full rounded border-gray-300" :name="`items[${index}][description]`" x-model="line.description"></label>
                        <label>Existing unit <select class="mt-1 w-full rounded border-gray-300" :name="`items[${index}][unit_id]`" x-model="line.unit_id"><option value="">Create new unit below</option>@foreach ($units as $unit)<option value="{{ $unit->id }}">{{ $unit->name }} ({{ $unit->abbreviation }})</option>@endforeach</select></label>
                        <label x-show="!line.unit_id">New unit name <input class="mt-1 w-full rounded border-gray-300" :name="`items[${index}][new_unit_name]`" x-model="line.new_unit_name" :disabled="!!line.unit_id"></label>
                        <label x-show="!line.unit_id">New unit abbreviation <input class="mt-1 w-full rounded border-gray-300" :name="`items[${index}][new_unit_abbreviation]`" x-model="line.new_unit_abbreviation" :disabled="!!line.unit_id"></label>
                        <label>Category <select class="mt-1 w-full rounded border-gray-300" :name="`items[${index}][category_id]`" x-model="line.category_id"><option value="">Select category</option>@foreach ($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label>
                        <label>UACS account <select class="mt-1 w-full rounded border-gray-300" :name="`items[${index}][chart_of_account_id]`" x-model="line.chart_of_account_id"><option value="">Select account</option>@foreach ($accounts as $account)<option value="{{ $account->id }}">{{ $account->code }} - {{ $account->name }}</option>@endforeach</select></label>
                        <label>Quantity <input class="mt-1 w-full rounded border-gray-300" :name="`items[${index}][quantity]`" x-model="line.quantity"></label>
                        <label>Unit cost <input class="mt-1 w-full rounded border-gray-300" :name="`items[${index}][unit_cost]`" x-model="line.unit_cost"></label>
                        <label>Total <input class="mt-1 w-full rounded border-gray-300" :name="`items[${index}][total]`" x-model="line.total"></label>
                        <label>Classification <select class="mt-1 w-full rounded border-gray-300" :name="`items[${index}][classification]`" x-model="line.classification"><option value="auto">Automatic</option><option value="supply">Supply (override)</option><option value="semi_expendable_low">Low-value semi-expendable (override)</option><option value="semi_expendable_high">High-value semi-expendable (override)</option><option value="ppe">PPE (override)</option></select></label>
                    </div>
                    <p class="text-sm text-gray-600">Automatic classification: <span x-text="estimate(line)"></span></p>
                </div>
            </template>
            <div class="flex flex-wrap gap-3">
                <button type="button" class="rounded border border-indigo-700 px-4 py-2 text-indigo-700" @click="add()">Add line</button>
                <x-primary-button>Confirm and save PO</x-primary-button>
            </div>
        </form>
        <form method="POST" action="{{ route('purchase-orders.cancel') }}" class="mt-4">@csrf <button type="submit" class="text-sm text-red-700">Cancel preview</button></form>
    </div>
</x-app-layout>
