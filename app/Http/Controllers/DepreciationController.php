<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivatePpeDepreciationRequest;
use App\Http\Requests\ReverseDepreciationRequest;
use App\Models\DepreciationEntry;
use App\Models\PropertyRecord;
use App\Services\DepreciationService;
use App\Services\StraightLineDepreciation;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DepreciationController extends Controller
{
    public function activate(ActivatePpeDepreciationRequest $request, PropertyRecord $propertyRecord, DepreciationService $service): RedirectResponse
    {
        $service->activate($propertyRecord, $request->validated('available_for_use_date'), $request->user());

        return back()->with('status', 'Available-for-use date and depreciation estimates recorded.');
    }

    public function reverse(ReverseDepreciationRequest $request, DepreciationEntry $depreciationEntry, DepreciationService $service): RedirectResponse
    {
        $service->reverse($depreciationEntry, $request->validated('document_date'), $request->validated('reason'), $request->user());

        return redirect()->route('ppe.show', $depreciationEntry->property_record_id)->with('status', 'Depreciation reversal posted.');
    }

    public function schedule(Request $request, StraightLineDepreciation $calculator): View
    {
        Gate::authorize('viewAny', PropertyRecord::class);
        $filters = $request->validate(['period' => ['nullable', 'date_format:Y-m']]);
        $period = isset($filters['period'])
            ? CarbonImmutable::createFromFormat('!Y-m', $filters['period'])
            : CarbonImmutable::now('Asia/Manila')->subMonthNoOverflow()->startOfMonth();
        $records = PropertyRecord::where('classification', 'ppe')
            ->where(fn ($query) => $query->whereNotNull('available_for_use_date')
                ->orWhereHas('depreciationEntries', fn ($query) => $query->whereDate('period', $period->toDateString())))
            ->with(['item', 'depreciationEntries' => fn ($query) => $query
                ->whereDate('period', $period->toDateString())
                ->whereHas('document', fn ($query) => $query->where('status', 'posted'))
                ->with(['document', 'reversal.document'])->orderBy('revision')])
            ->orderBy('property_number')->paginate(25)->withQueryString();
        $rows = $records->getCollection()->map(function ($record) use ($calculator, $period): array {
            $formula = null;
            if ($record->available_for_use_date && $record->useful_life_months && $record->residual_value !== null
                && in_array($record->status, ['available', 'issued', 'missing', 'damaged'], true)) {
                $formula = $calculator->amount((string) $record->acquisition_cost, (string) $record->residual_value,
                    (int) $record->useful_life_months, CarbonImmutable::parse($record->available_for_use_date), $period);
            }
            $net = '0.00';
            foreach ($record->depreciationEntries as $entry) {
                $net = bcadd($net, (string) $entry->amount, 2);
                if ($entry->reversal && $entry->reversal->document->status === 'posted') {
                    $net = bcadd($net, (string) $entry->reversal->amount, 2);
                }
            }

            return ['record' => $record, 'formula' => $formula, 'net' => $net];
        });

        return view('ppe.depreciation-schedule', ['records' => $records, 'rows' => $rows, 'period' => $period]);
    }
}
