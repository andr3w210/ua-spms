<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmPurchaseOrderRequest;
use App\Http\Requests\StartPurchaseOrderRequest;
use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\ClassificationMapping;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Office;
use App\Models\PoImport;
use App\Models\PurchaseOrder;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\PoImportService;
use App\Services\PurchaseOrderService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseOrderController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', PurchaseOrder::class);

        return view('purchase-orders.index', ['orders' => PurchaseOrder::with(['supplier', 'fund'])->latest('id')->paginate(20)]);
    }

    public function create(): View
    {
        Gate::authorize('create', PurchaseOrder::class);

        return view('purchase-orders.create');
    }

    public function show(PurchaseOrder $purchaseOrder): View
    {
        Gate::authorize('viewAny', PurchaseOrder::class);
        $purchaseOrder->load(['supplier', 'fund', 'document.signatories', 'items.unit', 'items.category', 'items.chartOfAccount', 'import']);

        return view('purchase-orders.show', ['order' => $purchaseOrder]);
    }

    public function download(PurchaseOrder $purchaseOrder): StreamedResponse
    {
        Gate::authorize('viewAny', PurchaseOrder::class);
        $import = $purchaseOrder->import;
        abort_if($import === null, 404);
        abort_unless(Storage::disk('local')->exists($import->stored_path), 404, 'The original PO file is missing.');

        return Storage::disk('local')->download($import->stored_path, $import->original_name);
    }

    public function start(StartPurchaseOrderRequest $request, PoImportService $parser): RedirectResponse
    {
        $draft = ['source' => $request->validated('source'), 'token' => Str::random(40), 'values' => []];
        if ($draft['source'] === 'upload') {
            $file = $request->file('file');
            $hash = hash_file('sha256', $file->getRealPath());
            if ($hash === false) {
                throw new RuntimeException('Unable to hash the uploaded PO.');
            }
            if (PoImport::where('sha256', $hash)->exists()) {
                return back()->withErrors(['file' => 'This file has already been imported.']);
            }
            try {
                $draft['values'] = $parser->parse($file->getRealPath());
            } catch (RuntimeException $exception) {
                return back()->withErrors(['file' => $exception->getMessage()]);
            }
            $path = $file->store('po-previews', 'local');
            if ($path === false) {
                throw new RuntimeException('Unable to store the PO preview.');
            }
            $draft += ['path' => $path, 'sha256' => $hash, 'name' => $file->getClientOriginalName()];
        }
        $this->discard($request);
        $request->session()->put('po_preview', $draft);

        return redirect()->route('purchase-orders.preview');
    }

    public function preview(Request $request, PoImportService $parser): View|RedirectResponse
    {
        Gate::authorize('create', PurchaseOrder::class);
        $draft = $request->session()->get('po_preview');
        if (! is_array($draft)) {
            return redirect()->route('purchase-orders.create')->withErrors(['file' => 'Start a PO preview first.']);
        }
        $values = $draft['values'];
        $supplierMatches = Supplier::where('name', $values['supplier'] ?? '')->limit(2)->get();
        $values['supplier_id'] = $supplierMatches->count() === 1 ? $supplierMatches->first()->id : null;
        $values['new_supplier'] = $supplierMatches->isEmpty() ? ($values['supplier'] ?? '') : '';
        $fundMatches = Fund::where('fund_cluster', $values['fund_cluster'] ?? '')->limit(2)->get();
        $values['fund_id'] = $fundMatches->count() === 1 ? $fundMatches->first()->id : null;
        $lines = $values['items'] ?? [];
        if ($lines === []) {
            $lines = [[]];
        }
        foreach ($lines as &$line) {
            $name = $line['unit'] ?? '';
            $matches = Unit::where('name', $name)->orWhere('abbreviation', $name)->limit(2)->get();
            $line['unit_id'] = $matches->count() === 1 ? $matches->first()->id : null;
            $line['new_unit_name'] = $matches->isEmpty() ? $name : '';
            $line['new_unit_abbreviation'] = $matches->isEmpty() ? $name : '';
            $line['source_stock_number'] = $line['stock_number'] ?? '';
            $line['classification'] = 'auto';
        }
        unset($line);
        $oldLines = old('items');
        if (is_array($oldLines)) {
            $lines = array_values(array_filter($oldLines, 'is_array'));
            if ($lines === []) {
                $lines = [['classification' => 'auto']];
            }
        }
        $mappings = ClassificationMapping::all()->mapWithKeys(fn ($mapping) => [
            $mapping->category_id.':'.$mapping->chart_of_account_id => $mapping->classification->value,
        ]);
        $settings = Setting::whereIn('key', ['semi_expendable_low_value_max', 'ppe_min'])->pluck('value', 'key');
        if ($settings->count() !== 2) {
            throw new RuntimeException('Classification thresholds are not configured.');
        }

        return view('purchase-orders.preview', [
            'draft' => $draft, 'values' => $values, 'lines' => $lines,
            'suppliers' => Supplier::orderBy('name')->get(), 'funds' => Fund::orderBy('name')->get(),
            'offices' => Office::with('campus')->orderBy('name')->get(), 'employees' => Employee::orderBy('name')->get(),
            'units' => Unit::orderBy('name')->get(), 'categories' => Category::orderBy('name')->get(),
            'accounts' => ChartOfAccount::orderBy('code')->get(), 'mappings' => $mappings, 'settings' => $settings,
            'previewErrors' => $draft['source'] === 'upload' ? $parser->diagnostics($draft['values']) : [],
        ]);
    }

    public function confirm(ConfirmPurchaseOrderRequest $request, PurchaseOrderService $service): RedirectResponse
    {
        $draft = $request->session()->get('po_preview');
        if ($draft['source'] === 'upload' && PoImport::where('sha256', $draft['sha256'])->exists()) {
            return back()->withInput()->withErrors(['file' => 'This file has already been imported.']);
        }
        try {
            $po = $service->confirm($request->validated(), $draft, $request->user());
        } catch (QueryException $exception) {
            if (PurchaseOrder::withTrashed()->where('po_number', $request->validated('po_number'))->exists()
                || ($draft['source'] === 'upload' && PoImport::where('sha256', $draft['sha256'])->exists())) {
                return back()->withInput()->withErrors(['po_number' => 'The PO number or uploaded file has already been saved.']);
            }
            throw $exception;
        }
        $this->discard($request);

        return redirect()->route('purchase-orders.index')->with('status', 'PO '.$po->po_number.' saved.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        Gate::authorize('create', PurchaseOrder::class);
        $this->discard($request);

        return redirect()->route('purchase-orders.create');
    }

    private function discard(Request $request): void
    {
        $old = $request->session()->pull('po_preview');
        if (is_array($old) && isset($old['path']) && ! Storage::disk('local')->delete($old['path'])) {
            Log::warning('Unable to remove a PO preview file.', ['path' => $old['path']]);
        }
    }

    public function template(): StreamedResponse
    {
        Gate::authorize('create', PurchaseOrder::class);

        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'w');
            $rows = array_fill(1, 45, array_fill(0, 6, ''));
            $rows[3][0] = 'PURCHASE ORDER';
            $rows[7][0] = 'Supplier: Example Supplier';
            $rows[7][3] = 'P.O. No.: PO-EXAMPLE';
            $rows[8][3] = 'Date: 2026-01-01';
            $rows[9][3] = 'Mode of Procurement: Public Bidding';
            $rows[13][0] = 'Place of Delivery: Sibalom';
            $rows[14][0] = 'Date of Delivery: 2026-01-30';
            $rows[15] = ['Stock/ Property No.', 'Unit', 'Description', 'Quantity', 'Unit Cost', 'Amount'];
            $rows[16] = ['', 'piece', 'Example item', '2', '100.00', '200.00'];
            $rows[32][0] = '(Total Amount in Words)';
            $rows[45][0] = 'Fund Cluster: 01';
            foreach ($rows as $row) {
                fputcsv($output, $row, ',', '"', '');
            }
            fclose($output);
        }, 'po-template.csv', ['Content-Type' => 'text/csv']);
    }
}
