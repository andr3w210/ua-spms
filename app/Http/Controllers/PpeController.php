<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReversePpeDocumentRequest;
use App\Http\Requests\StorePpeCustodyRequest;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Office;
use App\Models\PropertyDocumentItem;
use App\Models\PropertyRecord;
use App\Services\SemiExpendableCustodyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PpeController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', PropertyRecord::class);

        return view('ppe.index', ['records' => PropertyRecord::where('classification', 'ppe')
            ->with(['item', 'currentAssignment.employee'])->orderBy('property_number')->paginate(25)]);
    }

    public function show(PropertyRecord $propertyRecord): View
    {
        Gate::authorize('view', $propertyRecord);
        abort_unless($propertyRecord->classification === 'ppe', 404);
        $propertyRecord->load(['item', 'fund', 'iarItem.iar.document', 'assignments.employee',
            'assignments.office', 'assignments.document',
            'depreciationEntries' => fn ($query) => $query->whereHas('document', fn ($query) => $query->where('status', 'posted'))->with(['document', 'reversal.document'])->orderBy('period')->orderBy('revision')]);
        $accumulated = '0.00';
        foreach ($propertyRecord->depreciationEntries as $entry) {
            $accumulated = bcadd($accumulated, (string) $entry->amount, 2);
            if ($entry->reversal && $entry->reversal->document->status === 'posted') {
                $accumulated = bcadd($accumulated, (string) $entry->reversal->amount, 2);
            }
        }

        return view('ppe.show', [
            'record' => $propertyRecord, 'accumulated' => $accumulated,
            'carryingAmount' => bcsub((string) $propertyRecord->acquisition_cost, $accumulated, 2),
        ]);
    }

    public function registry(Request $request): View
    {
        Gate::authorize('viewAny', PropertyRecord::class);
        $filters = $request->validate([
            'fund_id' => ['nullable', 'integer', 'exists:funds,id'],
            'office_id' => ['nullable', 'integer', 'exists:offices,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $lines = PropertyDocumentItem::whereHas('propertyRecord', fn ($query) => $query->where('classification', 'ppe'))
            ->whereHas('document', function ($query) use ($filters): void {
                $query->where('status', 'posted')->where(
                    fn ($query) => $query->whereIn('type', ['PAR', 'RRPPE', 'PTR'])
                        ->orWhereHas('reversedDocument', fn ($query) => $query->whereIn('type', ['PAR', 'RRPPE', 'PTR']))
                );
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
            })->with(['document.reversedDocument', 'propertyRecord.item'])->latest('id')->paginate(25)->withQueryString();

        return view('ppe.registry', [
            'lines' => $lines, 'filters' => $filters,
            'funds' => Fund::orderBy('name')->get(), 'offices' => Office::orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', PropertyRecord::class);
        $type = $request->validate(['type' => ['required', 'in:PAR,RRPPE,PTR']])['type'];

        return view('ppe.create', [
            'type' => $type, 'funds' => Fund::orderBy('name')->get(),
            'offices' => Office::orderBy('name')->get(), 'employees' => Employee::orderBy('name')->get(),
            'records' => PropertyRecord::where('classification', 'ppe')
                ->where('status', $type === 'PAR' ? 'available' : 'issued')
                ->with(['item', 'fund', 'currentAssignment.employee'])->orderBy('property_number')->get(),
        ]);
    }

    public function store(StorePpeCustodyRequest $request, SemiExpendableCustodyService $service): RedirectResponse
    {
        $data = $request->validated();
        $document = $service->post($data['type'], $data, $request->user());

        return redirect()->route('ppe.documents.show', $document)->with('status', $data['type'].' posted.');
    }

    public function document(Document $document): View
    {
        Gate::authorize('viewAny', PropertyRecord::class);
        abort_unless(in_array($document->type, ['PAR', 'RRPPE', 'PTR'], true)
            || ($document->type === 'REV' && in_array($document->reversedDocument?->type, ['PAR', 'RRPPE', 'PTR'], true)), 404);
        $document->load(['signatories', 'propertyDocumentItems.propertyRecord.item', 'reversals', 'reversedDocument']);

        return view('ppe.document', ['document' => $document, 'employees' => Employee::orderBy('name')->get()]);
    }

    public function reverse(ReversePpeDocumentRequest $request, Document $document, SemiExpendableCustodyService $service): RedirectResponse
    {
        abort_unless(in_array($document->type, ['PAR', 'RRPPE', 'PTR'], true), 404);
        $reversal = $service->reverse($document, $request->validated(), $request->user());

        return redirect()->route('ppe.documents.show', $reversal)->with('status', 'Custody reversal posted.');
    }
}
