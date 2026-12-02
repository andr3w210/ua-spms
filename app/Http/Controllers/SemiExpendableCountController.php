<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Fund;
use App\Models\Iar;
use App\Models\Office;
use App\Models\PhysicalCount;
use App\Services\SemiExpendableCountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SemiExpendableCountController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Iar::class);

        return view('semi-expendable.count-index', [
            'counts' => PhysicalCount::whereHas('document', fn ($query) => $query->where('type', 'RPCSP'))
                ->with('document.reversals')->latest('id')->paginate(20),
        ]);
    }

    public function create(Request $request, SemiExpendableCountService $service): View
    {
        Gate::authorize('create', PhysicalCount::class);
        $filters = $request->validate([
            'fund_id' => ['nullable', 'integer', Rule::exists('funds', 'id')->whereNull('deleted_at')],
            'office_id' => ['nullable', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
        ]);
        $records = collect();
        if (isset($filters['fund_id'], $filters['office_id'])) {
            $records = $service->records((int) $filters['fund_id'], (int) $filters['office_id']);
            $records->load(['item', 'currentAssignment.employee']);
        }

        return view('semi-expendable.count-create', [
            'filters' => $filters, 'records' => $records, 'funds' => Fund::orderBy('name')->get(),
            'offices' => Office::orderBy('name')->get(), 'employees' => Employee::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, SemiExpendableCountService $service): RedirectResponse
    {
        Gate::authorize('create', PhysicalCount::class);
        $count = $service->post($request->only(['count_date', 'fund_id', 'office_id', 'responsibility_center_code', 'counted_by', 'items']), $request->user());

        return redirect()->route('semi-expendable.counts.show', $count)->with('status', 'Physical count posted.');
    }

    public function show(PhysicalCount $physicalCount): View
    {
        Gate::authorize('viewAny', Iar::class);
        abort_unless($physicalCount->document->type === 'RPCSP', 404);
        $physicalCount->load(['document.signatories', 'document.reversals.signatories', 'propertyItems.propertyRecord.item', 'propertyItems.assignment.employee']);

        return view('semi-expendable.count-show', ['count' => $physicalCount, 'employees' => Employee::orderBy('name')->get()]);
    }

    public function reverse(Request $request, PhysicalCount $physicalCount, SemiExpendableCountService $service): RedirectResponse
    {
        Gate::authorize('create', PhysicalCount::class);
        $service->reverse($physicalCount, $request->only(['document_date', 'reason', 'signatory_id']), $request->user());

        return redirect()->route('semi-expendable.counts.show', $physicalCount)->with('status', 'Count reversed. Create a new count if a correction is needed.');
    }
}
