<?php

namespace App\Http\Controllers;

use App\Models\Fund;
use App\Models\Item;
use App\Models\Ris;
use App\Services\InventoryReportService;
use App\Services\Pdf\InventoryReportPdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InventoryReportController extends Controller
{
    public function stockCard(Request $request, InventoryReportService $service): View
    {
        return $this->ledger($request, $service, false);
    }

    public function suppliesLedger(Request $request, InventoryReportService $service): View
    {
        return $this->ledger($request, $service, true);
    }

    public function stockCardPdf(
        Request $request,
        InventoryReportService $service,
        InventoryReportPdfService $pdf,
    ): Response {
        Gate::authorize('viewAny', Ris::class);
        $filters = $request->validate([
            'fund_id' => ['nullable', 'integer', Rule::exists('funds', 'id')],
            'item_id' => ['nullable', 'integer', Rule::exists('items', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        if (! isset($filters['fund_id'], $filters['item_id'])) {
            throw ValidationException::withMessages(['item_id' => 'Select a fund and item before printing.']);
        }
        [$from, $to] = $this->reportDates($filters);

        return $pdf->stockCard(
            Fund::withTrashed()->findOrFail($filters['fund_id']),
            Item::withTrashed()->findOrFail($filters['item_id']),
            $service->ledger($filters['fund_id'], $filters['item_id'], $from, $to),
            $from,
            $to,
            $request->user(),
        );
    }

    public function suppliesLedgerPdf(
        Request $request,
        InventoryReportService $service,
        InventoryReportPdfService $pdf,
    ): Response {
        Gate::authorize('viewAny', Ris::class);
        $filters = $request->validate([
            'fund_id' => ['nullable', 'integer', Rule::exists('funds', 'id')],
            'item_id' => ['nullable', 'integer', Rule::exists('items', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        if (! isset($filters['fund_id'], $filters['item_id'])) {
            throw ValidationException::withMessages(['item_id' => 'Select a fund and item before printing.']);
        }
        [$from, $to] = $this->reportDates($filters);

        return $pdf->suppliesLedger(
            Fund::withTrashed()->findOrFail($filters['fund_id']),
            Item::withTrashed()->findOrFail($filters['item_id']),
            $service->ledger($filters['fund_id'], $filters['item_id'], $from, $to),
            $from,
            $to,
            $request->user(),
        );
    }

    public function rsmiPdf(
        Request $request,
        InventoryReportService $service,
        InventoryReportPdfService $pdf,
    ): Response {
        Gate::authorize('viewAny', Ris::class);
        $filters = $request->validate([
            'fund_id' => ['nullable', 'integer', Rule::exists('funds', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        if (! isset($filters['fund_id'])) {
            throw ValidationException::withMessages(['fund_id' => 'Select a fund before printing.']);
        }
        [$from, $to] = $this->reportDates($filters);

        return $pdf->rsmi(Fund::withTrashed()->findOrFail($filters['fund_id']), $from, $to, $request->user());
    }

    private function ledger(Request $request, InventoryReportService $service, bool $showValues): View
    {
        Gate::authorize('viewAny', Ris::class);
        $filters = $request->validate([
            'fund_id' => ['nullable', 'integer', Rule::exists('funds', 'id')],
            'item_id' => ['nullable', 'integer', Rule::exists('items', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = $filters['from'] ?? now()->startOfMonth()->format('Y-m-d');
        $to = $filters['to'] ?? now()->format('Y-m-d');
        if ($from > $to) {
            throw ValidationException::withMessages(['to' => 'The end date must not precede the start date.']);
        }
        $ledger = isset($filters['fund_id'], $filters['item_id'])
            ? $service->ledger($filters['fund_id'], $filters['item_id'], $from, $to) : null;

        return view('reports.ledger', [
            'showValues' => $showValues, 'ledger' => $ledger, 'from' => $from, 'to' => $to, 'filters' => $filters,
            'funds' => Fund::withTrashed()->orderBy('name')->get(), 'items' => Item::withTrashed()->orderBy('name')->get(),
        ]);
    }

    public function rsmi(Request $request, InventoryReportService $service): View
    {
        Gate::authorize('viewAny', Ris::class);
        $filters = $request->validate([
            'fund_id' => ['nullable', 'integer', Rule::exists('funds', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = $filters['from'] ?? now()->startOfMonth()->format('Y-m-d');
        $to = $filters['to'] ?? now()->format('Y-m-d');
        if ($from > $to) {
            throw ValidationException::withMessages(['to' => 'The end date must not precede the start date.']);
        }

        return view('reports.rsmi', [
            'rows' => isset($filters['fund_id']) ? $service->rsmi($filters['fund_id'], $from, $to) : null,
            'funds' => Fund::withTrashed()->orderBy('name')->get(), 'filters' => $filters, 'from' => $from, 'to' => $to,
        ]);
    }

    private function reportDates(array $filters): array
    {
        $from = $filters['from'] ?? now()->startOfMonth()->format('Y-m-d');
        $to = $filters['to'] ?? now()->format('Y-m-d');
        if ($from > $to) {
            throw ValidationException::withMessages(['to' => 'The end date must not precede the start date.']);
        }

        return [$from, $to];
    }
}
