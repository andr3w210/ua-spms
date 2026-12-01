<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRisRequest;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Item;
use App\Models\Office;
use App\Models\Ris;
use App\Services\DocumentReversalService;
use App\Services\RisService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RisController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Ris::class);

        return view('ris.index', ['risDocuments' => Ris::with('document.reversals')->latest('id')->paginate(20)]);
    }

    public function create(): View
    {
        Gate::authorize('create', Ris::class);

        return view('ris.create', [
            'funds' => Fund::orderBy('name')->get(), 'offices' => Office::orderBy('name')->get(),
            'employees' => Employee::orderBy('name')->get(),
            'items' => Item::whereHas('stockMovements', fn ($query) => $query->where('quantity', '>', 0))
                ->with('unit')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreRisRequest $request, RisService $service): RedirectResponse
    {
        $ris = $service->create($request->validated(), $request->user());

        return redirect()->route('ris.show', $ris)->with('status', 'RIS draft created.');
    }

    public function show(Ris $ris): View
    {
        Gate::authorize('view', $ris);
        $ris->load(['document.signatories', 'document.reversals', 'items.item.unit']);

        return view('ris.show', ['ris' => $ris, 'employees' => Employee::orderBy('name')->get()]);
    }

    public function advance(Request $request, Ris $ris, RisService $service): RedirectResponse
    {
        Gate::authorize('update', $ris);
        $data = $request->validate(['status' => ['required', 'in:submitted,approved']]);
        $service->advance($ris, $data['status']);

        return back()->with('status', 'RIS status updated.');
    }

    public function issue(Request $request, Ris $ris, RisService $service): RedirectResponse
    {
        Gate::authorize('update', $ris);
        $data = $request->validate(['quantities' => ['required', 'array']]);
        $service->issue($ris, $data['quantities']);

        return back()->with('status', 'RIS issued.');
    }

    public function reverse(Request $request, Ris $ris, DocumentReversalService $service): RedirectResponse
    {
        Gate::authorize('update', $ris);
        $service->reverse($ris->document, $request->only(['document_date', 'reason', 'signatory_id']), $request->user());

        return back()->with('status', 'RIS reversal posted.');
    }
}
