<?php

namespace App\Http\Controllers;

use App\Models\Fund;
use App\Models\Office;
use App\Models\PropertyRecord;
use App\Services\Pdf\PropertyLabelPdfService;
use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PropertyLabelController extends Controller
{
    public function index(): View
    {
        $user = request()->user();
        Gate::forUser($user)->authorize('viewAny', PropertyRecord::class);
        $offices = Office::query()->orderBy('name');
        if ($user->hasAnyRole(Roles::requesterRoles())) {
            $offices->whereKey($user->employee?->office_id ?? 0);
        }

        return view('property-labels.index', [
            'funds' => Fund::orderBy('name')->get(),
            'offices' => $offices->get(),
        ]);
    }

    public function pdf(Request $request, PropertyLabelPdfService $service): Response
    {
        $filters = $request->validate([
            'record_id' => ['nullable', 'integer', 'exists:property_records,id'],
            'classification' => ['nullable', 'in:ppe,semi,semi_expendable_low,semi_expendable_high'],
            'fund_id' => ['nullable', 'integer', 'exists:funds,id'],
            'office_id' => ['nullable', 'integer', 'exists:offices,id'],
        ]);

        return $service->download($filters, $request->user());
    }
}
