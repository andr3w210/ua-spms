<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivatePpeDepreciationRequest;
use App\Http\Requests\ReverseDepreciationRequest;
use App\Models\DepreciationEntry;
use App\Models\PropertyRecord;
use App\Services\DepreciationService;
use App\Services\DepreciationScheduleService;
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

    public function schedule(Request $request, DepreciationScheduleService $schedule): View
    {
        Gate::authorize('viewAny', PropertyRecord::class);
        $filters = $request->validate(['period' => ['nullable', 'date_format:Y-m']]);
        $period = isset($filters['period'])
            ? CarbonImmutable::createFromFormat('!Y-m', $filters['period'])
            : CarbonImmutable::now('Asia/Manila')->subMonthNoOverflow()->startOfMonth();
        [$records, $rows] = $schedule->paginate($period);

        return view('ppe.depreciation-schedule', ['records' => $records, 'rows' => $rows, 'period' => $period]);
    }
}
