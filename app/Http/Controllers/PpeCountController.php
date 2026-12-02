<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApprovePpeCountRequest;
use App\Http\Requests\ReversePpeDocumentRequest;
use App\Http\Requests\StorePpeCountRequest;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Item;
use App\Models\Office;
use App\Models\PhysicalCount;
use App\Models\PropertyRecord;
use App\Services\PpeCountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PpeCountController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', PropertyRecord::class);

        return view('ppe.count-index', ['counts' => PhysicalCount::whereHas('document', fn ($query) => $query->where('type', 'RPCPPE'))
            ->with('document')->latest('id')->paginate(20)]);
    }

    public function create(Request $request, PpeCountService $service): View
    {
        Gate::authorize('create', PropertyRecord::class);
        $filters = $request->validate([
            'fund_id' => ['nullable', 'integer', Rule::exists('funds', 'id')->whereNull('deleted_at')],
            'office_id' => ['nullable', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
        ]);
        $records = collect();
        if (isset($filters['fund_id'], $filters['office_id'])) {
            $records = $service->records((int) $filters['fund_id'], (int) $filters['office_id']);
            $records->load(['item', 'currentAssignment.employee']);
        }

        return view('ppe.count-create', [
            'filters' => $filters, 'records' => $records, 'funds' => Fund::orderBy('name')->get(),
            'offices' => Office::orderBy('name')->get(), 'employees' => Employee::orderBy('name')->get(),
            'items' => Item::whereHas('category', fn ($query) => $query->where('type', 'property'))->orderBy('name')->get(),
        ]);
    }

    public function store(StorePpeCountRequest $request, PpeCountService $service): RedirectResponse
    {
        $count = $service->create($request->validated(), $request->user());

        return redirect()->route('ppe.counts.show', $count)->with('status', 'Count draft created.');
    }

    public function show(PhysicalCount $physicalCount): View
    {
        Gate::authorize('viewAny', PropertyRecord::class);
        abort_unless($physicalCount->document->type === 'RPCPPE', 404);
        $physicalCount->load(['document.signatories', 'adjustmentDocument.reversals',
            'propertyItems.propertyRecord.item', 'propertyItems.assignment.employee',
            'ppeSurpluses.item', 'ppeSurpluses.custodian', 'ppeSurpluses.propertyRecord']);

        return view('ppe.count-show', ['count' => $physicalCount, 'employees' => Employee::orderBy('name')->get()]);
    }

    public function submit(Request $request, PhysicalCount $physicalCount, PpeCountService $service): RedirectResponse
    {
        Gate::authorize('create', PropertyRecord::class);
        abort_unless($physicalCount->document->type === 'RPCPPE', 404);
        $service->submit($physicalCount, $request->user());

        return back()->with('status', 'Count submitted.');
    }

    public function approve(ApprovePpeCountRequest $request, PhysicalCount $physicalCount, PpeCountService $service): RedirectResponse
    {
        abort_unless($physicalCount->document->type === 'RPCPPE', 404);
        Gate::authorize('approveCount', [PropertyRecord::class, $physicalCount]);
        $data = $request->validated();
        $service->approve($physicalCount, $data['adjustment_date'], $request->user());

        return back()->with('status', 'Count approved and adjustments posted.');
    }

    public function reverseAdjustment(ReversePpeDocumentRequest $request, PhysicalCount $physicalCount, PpeCountService $service): RedirectResponse
    {
        abort_unless($physicalCount->document->type === 'RPCPPE', 404);
        $service->reverseAdjustment($physicalCount, $request->validated(), $request->user());

        return back()->with('status', 'Adjustment reversal posted.');
    }
}
