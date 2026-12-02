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
use App\Services\Pdf\SupplyDocumentPdfService;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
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
        $user = request()->user();
        $offices = Office::orderBy('name');
        if (! $user->hasAnyRole(Roles::supplyTransactionRoles())) {
            $offices->whereKey($user->employee?->office_id);
        }

        return view('ris.create', [
            'funds' => Fund::orderBy('name')->get(), 'offices' => $offices->get(),
            'employees' => Employee::orderBy('name')->get(),
            'items' => Item::whereHas('stockMovements', fn ($query) => $query->where('quantity', '>', 0))
                ->with('unit')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreRisRequest $request, RisService $service): RedirectResponse
    {
        Gate::authorize('createForOffice', [Ris::class, (int) $request->validated('office_id')]);
        $ris = $service->create($request->validated(), $request->user());

        return redirect()->route('ris.show', $ris)->with('status', 'RIS draft created.');
    }

    public function show(Ris $ris): View
    {
        Gate::authorize('view', $ris);
        $ris->load(['document.signatories', 'document.reversals', 'items.item.unit']);

        return view('ris.show', ['ris' => $ris, 'employees' => Employee::orderBy('name')->get()]);
    }

    public function pdf(Ris $ris, SupplyDocumentPdfService $service): Response
    {
        Gate::authorize('view', $ris);

        return $service->ris($ris, request()->user());
    }

    public function advance(Request $request, Ris $ris, RisService $service): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:submitted,approved']]);
        Gate::authorize($data['status'] === 'submitted' ? 'submit' : 'approve', $ris);
        $service->advance($ris, $data['status'], $request->user());

        return back()->with('status', 'RIS status updated.');
    }

    public function issue(Request $request, Ris $ris, RisService $service): RedirectResponse
    {
        Gate::authorize('issue', $ris);
        $data = $request->validate(['quantities' => ['required', 'array']]);
        $service->issue($ris, $data['quantities'], $request->user());

        return back()->with('status', 'RIS issued.');
    }

    public function reverse(Request $request, Ris $ris, DocumentReversalService $service): RedirectResponse
    {
        Gate::authorize('reverse', $ris);
        $service->reverse($ris->document, $request->only(['document_date', 'reason', 'signatory_id']), $request->user());

        return back()->with('status', 'RIS reversal posted.');
    }
}
