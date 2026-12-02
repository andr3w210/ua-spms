<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Iar;
use App\Models\Office;
use App\Models\PhysicalCount;
use App\Models\PropertyDocumentItem;
use App\Models\PropertyRecord;
use App\Services\SemiExpendableCustodyService;
use App\Services\SemiExpendableReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SemiExpendableController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Iar::class);

        return view('semi-expendable.index', [
            'records' => PropertyRecord::whereIn('classification', ['semi_expendable_low', 'semi_expendable_high'])
                ->with(['item', 'assignments.employee'])->orderBy('property_number')->paginate(25),
        ]);
    }

    public function show(PropertyRecord $propertyRecord): View
    {
        Gate::authorize('viewAny', Iar::class);
        abort_unless(in_array($propertyRecord->classification, ['semi_expendable_low', 'semi_expendable_high'], true), 404);
        $propertyRecord->load(['item', 'fund', 'iarItem.iar.document', 'assignments.employee', 'assignments.office', 'assignments.document']);

        return view('semi-expendable.show', ['record' => $propertyRecord]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', PhysicalCount::class);
        $data = $request->validate(['type' => ['required', 'in:ICS,RRSP']]);

        return view('semi-expendable.create', [
            'type' => $data['type'], 'funds' => Fund::orderBy('name')->get(),
            'offices' => Office::orderBy('name')->get(), 'employees' => Employee::orderBy('name')->get(),
            'records' => PropertyRecord::whereIn('classification', ['semi_expendable_low', 'semi_expendable_high'])
                ->where('status', $data['type'] === 'ICS' ? 'available' : 'issued')
                ->with(['item', 'fund', 'assignments.employee'])->orderBy('property_number')->get(),
        ]);
    }

    public function store(Request $request, SemiExpendableCustodyService $service): RedirectResponse
    {
        Gate::authorize('create', PhysicalCount::class);
        $type = $request->validate(['type' => ['required', 'in:ICS,RRSP']])['type'];
        $document = $service->post($type, $request->only(['document_date', 'fund_id', 'office_id', 'responsibility_center_code', 'issued_by', 'received_by', 'records']), $request->user());

        return redirect()->route('semi-expendable.documents.show', $document)->with('status', $type.' posted.');
    }

    public function document(Document $document): View
    {
        Gate::authorize('viewAny', Iar::class);
        abort_unless(in_array($document->type, ['ICS', 'RRSP'], true)
            || ($document->type === 'REV' && in_array($document->reversedDocument?->type, ['ICS', 'RRSP'], true)), 404);
        $document->load(['signatories', 'propertyDocumentItems.propertyRecord.item', 'reversals', 'reversedDocument']);

        return view('semi-expendable.document', ['document' => $document, 'employees' => Employee::orderBy('name')->get()]);
    }

    public function reverse(Request $request, Document $document, SemiExpendableCustodyService $service): RedirectResponse
    {
        Gate::authorize('create', PhysicalCount::class);
        $reversal = $service->reverse($document, $request->only(['document_date', 'reason', 'signatory_id']), $request->user());

        return redirect()->route('semi-expendable.documents.show', $reversal)->with('status', 'Custody reversal posted.');
    }

    public function registry(Request $request): View
    {
        Gate::authorize('viewAny', Iar::class);
        $filters = $request->validate([
            'fund_id' => ['nullable', 'integer', 'exists:funds,id'],
            'office_id' => ['nullable', 'integer', 'exists:offices,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $lines = PropertyDocumentItem::whereHas('document', function ($query) use ($filters): void {
            $query->where(function ($query): void {
                $query->whereIn('type', ['ICS', 'RRSP'])->orWhereHas('reversedDocument', fn ($query) => $query->whereIn('type', ['ICS', 'RRSP']));
            })->where('status', 'posted');
            foreach (['fund_id', 'office_id'] as $field) {
                if (! empty($filters[$field])) {
                    $query->where($field, $filters[$field]);
                }
            }
            if (! empty($filters['from'])) {
                $query->whereDate('document_date', '>=', $filters['from']);
            }
            if (! empty($filters['to'])) {
                $query->whereDate('document_date', '<=', $filters['to']);
            }
        })->with(['document.signatories', 'document.reversedDocument', 'propertyRecord.item', 'propertyRecord.assignments.employee'])->latest('id')->paginate(25)->withQueryString();

        return view('semi-expendable.registry', [
            'lines' => $lines, 'filters' => $filters,
            'funds' => Fund::orderBy('name')->get(), 'offices' => Office::orderBy('name')->get(),
        ]);
    }

    public function reconcile(Request $request, Iar $iar, SemiExpendableReconciliationService $service): RedirectResponse
    {
        Gate::authorize('create', PhysicalCount::class);
        $service->reconcile($iar, $request->only(['document_date', 'custodian_id', 'reason']), $request->user());

        return back()->with('status', 'Semi-expendable receipt reconciled.');
    }

    public function reconcilePpe(Request $request, Iar $iar, SemiExpendableReconciliationService $service): RedirectResponse
    {
        Gate::authorize('create', PhysicalCount::class);
        $service->reconcilePpe($iar, $request->only(['document_date', 'custodian_id', 'reason']), $request->user());

        return back()->with('status', 'PPE receipt reconciled.');
    }
}
