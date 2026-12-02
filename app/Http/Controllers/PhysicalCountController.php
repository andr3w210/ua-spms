<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePhysicalCountRequest;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Item;
use App\Models\Office;
use App\Models\PhysicalCount;
use App\Services\DocumentReversalService;
use App\Services\Pdf\InventoryReportPdfService;
use App\Services\PhysicalCountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PhysicalCountController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', PhysicalCount::class);

        return view('physical-counts.index', ['counts' => PhysicalCount::whereHas('document', fn ($query) => $query->where('type', 'RPCI'))->with('document')->latest('id')->paginate(20)]);
    }

    public function create(): View
    {
        Gate::authorize('create', PhysicalCount::class);

        return view('physical-counts.create', [
            'funds' => Fund::orderBy('name')->get(), 'offices' => Office::orderBy('name')->get(),
            'employees' => Employee::orderBy('name')->get(),
            'items' => Item::whereHas('stockMovements', fn ($query) => $query->where('quantity', '>', 0))
                ->with('unit')->orderBy('name')->get(),
        ]);
    }

    public function store(StorePhysicalCountRequest $request, PhysicalCountService $service): RedirectResponse
    {
        $count = $service->create($request->validated(), $request->user());

        return redirect()->route('physical-counts.show', $count)->with('status', 'Count draft created.');
    }

    public function show(PhysicalCount $physicalCount): View
    {
        Gate::authorize('view', $physicalCount);
        abort_unless($physicalCount->document->type === 'RPCI', 404);
        $physicalCount->load(['document.signatories', 'adjustmentDocument.reversals', 'items.item.unit']);

        return view('physical-counts.show', ['count' => $physicalCount, 'employees' => Employee::orderBy('name')->get()]);
    }

    public function pdf(PhysicalCount $physicalCount, InventoryReportPdfService $service): Response
    {
        Gate::authorize('view', $physicalCount);
        abort_unless($physicalCount->document->type === 'RPCI', 404);

        return $service->rpci($physicalCount, request()->user());
    }

    public function submit(Request $request, PhysicalCount $physicalCount, PhysicalCountService $service): RedirectResponse
    {
        Gate::authorize('update', $physicalCount);
        abort_unless($physicalCount->document->type === 'RPCI', 404);
        $service->submit($physicalCount, $request->user());

        return back()->with('status', 'Count submitted.');
    }

    public function approve(Request $request, PhysicalCount $physicalCount, PhysicalCountService $service): RedirectResponse
    {
        Gate::authorize('update', $physicalCount);
        abort_unless($physicalCount->document->type === 'RPCI', 404);
        $data = $request->validate(['adjustment_date' => ['required', 'date_format:Y-m-d']]);
        $service->approve($physicalCount, $data['adjustment_date'], $request->user());

        return back()->with('status', 'Count approved and adjustments posted.');
    }

    public function reverseAdjustment(Request $request, PhysicalCount $physicalCount, DocumentReversalService $service): RedirectResponse
    {
        Gate::authorize('update', $physicalCount);
        abort_unless($physicalCount->document->type === 'RPCI', 404);
        $adjustment = $physicalCount->adjustmentDocument;
        abort_if($adjustment === null, 404);
        $service->reverse($adjustment, $request->only(['document_date', 'reason', 'signatory_id']), $request->user());

        return back()->with('status', 'Adjustment reversal posted.');
    }
}
