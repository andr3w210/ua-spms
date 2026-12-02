<?php

namespace App\Http\Controllers;

use App\Http\Requests\DisposalActionRequest;
use App\Http\Requests\StoreDisposalRequest;
use App\Http\Requests\StoreLossReportRequest;
use App\Http\Requests\StoreWasteRequest;
use App\Models\Disposal;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Item;
use App\Models\LossReport;
use App\Models\Office;
use App\Models\PropertyRecord;
use App\Services\DisposalService;
use App\Services\LossReportService;
use App\Services\WasteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DisposalController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Disposal::class);

        return view('disposal.index', [
            'reports' => LossReport::with(['document', 'propertyRecord'])->latest('id')->paginate(20, ['*'], 'loss_page'),
            'disposals' => Disposal::whereHas('document', fn ($query) => $query->where('type', 'IIRUP'))->with('document')->latest('id')->paginate(20, ['*'], 'disposal_page'),
            'wastes' => Document::where('type', 'WMR')->latest('id')->paginate(20, ['*'], 'waste_page'),
        ]);
    }

    public function createLoss(): View
    {
        Gate::authorize('create', Disposal::class);

        return view('disposal.loss-create', ['records' => $this->eligibleRecords(['available', 'issued', 'missing', 'damaged'])]);
    }

    public function storeLoss(StoreLossReportRequest $request, LossReportService $service): RedirectResponse
    {
        $report = $service->create($request->validated(), $request->user());

        return redirect()->route('disposal.loss.show', $report)->with('status', 'Loss report prepared.');
    }

    public function showLoss(LossReport $lossReport): View
    {
        Gate::authorize('viewAny', Disposal::class);
        $lossReport->load(['document.signatories', 'document.reversals', 'propertyRecord.item', 'assignment.employee', 'activeRelief.document']);

        return view('disposal.loss-show', ['report' => $lossReport]);
    }

    public function submitLoss(Request $request, LossReport $lossReport, LossReportService $service): RedirectResponse
    {
        $service->submit($lossReport, $request->user());

        return back()->with('status', 'Report submitted.');
    }

    public function approveLoss(DisposalActionRequest $request, LossReport $lossReport, LossReportService $service): RedirectResponse
    {
        $service->approve($lossReport, $request->validated('approved_on'), $request->user());

        return back()->with('status', 'Report approved; legal accountability remains pending documented relief.');
    }

    public function reverseLoss(DisposalActionRequest $request, LossReport $lossReport, LossReportService $service): RedirectResponse
    {
        $service->reverse($lossReport, $request->validated(), $request->user());

        return back()->with('status', 'Report reversal posted.');
    }

    public function recordRelief(DisposalActionRequest $request, LossReport $lossReport, LossReportService $service): RedirectResponse
    {
        $service->recordRelief($lossReport, $request->validated(), $request->user());

        return back()->with('status', 'External relief authority recorded.');
    }

    public function reverseRelief(DisposalActionRequest $request, LossReport $lossReport, LossReportService $service): RedirectResponse
    {
        $service->reverseRelief($lossReport, $request->validated(), $request->user());

        return back()->with('status', 'Relief record reversal posted; legal accountability remains pending.');
    }

    public function createDisposal(): View
    {
        Gate::authorize('create', Disposal::class);

        return view('disposal.create', ['records' => $this->eligibleRecords(['available', 'issued', 'damaged']),
            'employees' => Employee::orderBy('name')->get()]);
    }

    public function storeDisposal(StoreDisposalRequest $request, DisposalService $service): RedirectResponse
    {
        $disposal = $service->create($request->validated(), $request->user());

        return redirect()->route('disposal.iirup.show', $disposal)->with('status', 'IIRUP prepared.');
    }

    public function showDisposal(Disposal $disposal): View
    {
        Gate::authorize('viewAny', Disposal::class);
        abort_unless($disposal->document->type === 'IIRUP', 404);
        $disposal->load(['document.signatories', 'document.reversals', 'items.propertyRecord.item', 'inspections.employee']);

        return view('disposal.show', ['disposal' => $disposal]);
    }

    public function submitDisposal(Request $request, Disposal $disposal, DisposalService $service): RedirectResponse
    {
        $service->submit($disposal, $request->user());

        return back()->with('status', 'IIRUP submitted.');
    }

    public function reviewDisposal(Request $request, Disposal $disposal, DisposalService $service): RedirectResponse
    {
        $service->review($disposal, $request->user());

        return back()->with('status', 'IIRUP reviewed.');
    }

    public function approveDisposal(DisposalActionRequest $request, Disposal $disposal, DisposalService $service): RedirectResponse
    {
        $service->approve($disposal, $request->validated('approved_on'), $request->user());

        return back()->with('status', 'IIRUP approved and disposal recorded.');
    }

    public function reverseDisposal(DisposalActionRequest $request, Disposal $disposal, DisposalService $service): RedirectResponse
    {
        $service->reverse($disposal, $request->validated(), $request->user());

        return back()->with('status', 'Disposal reversal posted.');
    }

    public function createWaste(): View
    {
        Gate::authorize('create', Disposal::class);

        return view('disposal.waste-create', [
            'funds' => Fund::orderBy('name')->get(), 'offices' => Office::orderBy('name')->get(),
            'items' => Item::whereHas('category', fn ($query) => $query->where('type', 'supplies'))->orderBy('name')->get(),
        ]);
    }

    public function storeWaste(StoreWasteRequest $request, WasteService $service): RedirectResponse
    {
        $document = $service->create($request->validated(), $request->user());

        return redirect()->route('disposal.waste.show', $document)->with('status', 'WMR prepared.');
    }

    public function showWaste(Document $document): View
    {
        Gate::authorize('viewAny', Disposal::class);
        abort_unless($document->type === 'WMR', 404);
        $document->load(['wasteItems.item', 'signatories', 'reversals', 'stockMovements.issueAllocations']);

        return view('disposal.waste-show', ['document' => $document]);
    }

    public function submitWaste(Request $request, Document $document, WasteService $service): RedirectResponse
    {
        $service->submit($document, $request->user());

        return back()->with('status', 'WMR submitted.');
    }

    public function approveWaste(Request $request, Document $document, WasteService $service): RedirectResponse
    {
        $service->approve($document, $request->user());

        return back()->with('status', 'WMR approved and inventory issued.');
    }

    public function reverseWaste(DisposalActionRequest $request, Document $document, WasteService $service): RedirectResponse
    {
        $service->reverse($document, $request->validated(), $request->user());

        return back()->with('status', 'WMR reversal posted.');
    }

    private function eligibleRecords(array $statuses)
    {
        return PropertyRecord::whereIn('status', $statuses)->whereIn('classification', ['ppe', 'semi_expendable_low', 'semi_expendable_high'])
            ->with(['item', 'currentAssignment.employee'])->orderBy('property_number')->get();
    }
}
