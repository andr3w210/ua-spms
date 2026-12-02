<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreIarRequest;
use App\Models\Employee;
use App\Models\Iar;
use App\Models\Item;
use App\Models\Office;
use App\Models\PurchaseOrder;
use App\Services\DocumentReversalService;
use App\Services\IarService;
use App\Services\Pdf\SupplyDocumentPdfService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class IarController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Iar::class);

        return view('iars.index', ['iars' => Iar::with(['document.reversals', 'purchaseOrder'])->latest('id')->paginate(20)]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Iar::class);
        $filters = $request->validate(['purchase_order' => ['nullable', 'integer']]);
        $order = isset($filters['purchase_order']) ? PurchaseOrder::with('items.unit', 'items.item')->findOrFail($filters['purchase_order']) : null;
        $pending = $order ? $order->items->filter(fn ($line) => bccomp($line->quantity_received, $line->quantity, 3) < 0) : collect();

        return view('iars.create', [
            'orders' => PurchaseOrder::whereIn('status', ['imported', 'partially_delivered'])->orderBy('po_number')->get(),
            'order' => $order, 'pending' => $pending,
            'items' => Item::orderBy('name')->get(), 'offices' => Office::orderBy('name')->get(),
            'employees' => Employee::orderBy('name')->get(),
        ]);
    }

    public function store(StoreIarRequest $request, IarService $service): RedirectResponse
    {
        $po = PurchaseOrder::findOrFail($request->validated('purchase_order_id'));
        $iar = $service->create($po, $request->validated(), $request->user());

        return redirect()->route('iars.show', $iar)->with('status', 'IAR draft created.');
    }

    public function show(Iar $iar): View
    {
        Gate::authorize('view', $iar);
        $iar->load(['document.signatories', 'document.reversals', 'purchaseOrder', 'items.item', 'items.purchaseOrderItem']);

        return view('iars.show', ['iar' => $iar, 'employees' => Employee::orderBy('name')->get()]);
    }

    public function pdf(Iar $iar, SupplyDocumentPdfService $service): Response
    {
        Gate::authorize('view', $iar);

        return $service->iar($iar, request()->user());
    }

    public function advance(Request $request, Iar $iar, IarService $service): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:for_inspection,accepted,posted']]);
        Gate::authorize(match ($data['status']) {
            'for_inspection' => 'submit',
            'accepted' => 'accept',
            'posted' => 'post',
        }, $iar);
        if ($data['status'] === 'posted') {
            $service->post($iar, $request->user());
        } else {
            $service->advance($iar, $data['status'], $request->user());
        }

        return back()->with('status', 'IAR status updated.');
    }

    public function reverse(Request $request, Iar $iar, DocumentReversalService $service): RedirectResponse
    {
        Gate::authorize('reverse', $iar);
        $service->reverse($iar->document, $request->only(['document_date', 'reason', 'signatory_id']), $request->user());

        return back()->with('status', 'IAR reversal posted.');
    }
}
