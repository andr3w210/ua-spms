<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Fund;
use App\Models\Item;
use App\Models\PhysicalCount;
use App\Models\PropertyRecord;
use App\Models\User;
use App\Services\DepreciationScheduleService;
use App\Services\Excel\ExcelReportService;
use App\Services\InventoryReportService;
use App\Services\PropertyRegistryQueryService;
use App\Services\PropertyReportDataService;
use App\Support\Pdf\PdfOfficeFilter;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExcelExportController extends Controller
{
    public function stockCard(Request $request, InventoryReportService $reports, ExcelReportService $excel): BinaryFileResponse
    {
        $data = $this->ledgerRequest($request);
        $fund = Fund::withTrashed()->findOrFail($data['fund_id']);
        $item = Item::withTrashed()->findOrFail($data['item_id']);
        $ledger = $reports->ledger($fund->id, $item->id, $data['from'], $data['to']);
        $rows = collect($ledger['entries'])->map(fn ($entry) => [
            $entry['movement']->movement_date->format('Y-m-d'), $entry['movement']->document->document_number,
            (string) $entry['movement']->quantity, (string) $entry['balance_quantity'],
        ])->all();

        return $excel->download('Stock Card', ['Date', 'Document', 'Quantity Change', 'Balance Quantity'], $rows,
            ['C' => '0.000;[Red]-0.000', 'D' => '0.000'], 'stock-card.xlsx', 'Appendix 58', $item, $request->user(),
            $data, $fund->fund_cluster, $data['from'].' to '.$data['to']);
    }

    public function suppliesLedger(Request $request, InventoryReportService $reports, ExcelReportService $excel): BinaryFileResponse
    {
        $data = $this->ledgerRequest($request);
        $fund = Fund::withTrashed()->findOrFail($data['fund_id']);
        $item = Item::withTrashed()->findOrFail($data['item_id']);
        $ledger = $reports->ledger($fund->id, $item->id, $data['from'], $data['to']);
        $rows = collect($ledger['entries'])->map(fn ($entry) => [
            $entry['movement']->movement_date->format('Y-m-d'), $entry['movement']->document->document_number,
            (string) $entry['movement']->quantity, (string) $entry['amount'],
            (string) $entry['balance_quantity'], (string) $entry['balance_value'],
        ])->all();

        return $excel->download('Supplies Ledger Card', ['Date', 'Document', 'Quantity Change', 'Value Change', 'Balance Quantity', 'Balance Value'], $rows,
            ['C' => '0.000;[Red]-0.000', 'D' => '#,##0.00;[Red]-#,##0.00', 'E' => '0.000', 'F' => '#,##0.00'],
            'supplies-ledger.xlsx', 'Appendix 57', $item, $request->user(), $data, $fund->fund_cluster, $data['from'].' to '.$data['to']);
    }

    public function rsmi(Request $request, InventoryReportService $reports, ExcelReportService $excel): BinaryFileResponse
    {
        $filters = $this->rsmiRequest($request);
        $fund = Fund::withTrashed()->findOrFail($filters['fund_id']);
        $rows = $reports->rsmi($fund->id, $filters['from'], $filters['to'])->map(fn ($row) => [
            $row['office']->name, $row['item']->chartOfAccount?->code, $row['item']->stock_number,
            $row['item']->name, $row['item']->unit?->name, (string) $row['quantity'], (string) $row['amount'],
        ])->all();

        return $excel->download('Report of Supplies and Materials Issued', ['Office', 'UACS', 'Stock Number', 'Item', 'Unit', 'Quantity', 'Amount'], $rows,
            ['F' => '0.000', 'G' => '#,##0.00'], 'rsmi.xlsx', 'Appendix 64', $fund, $request->user(),
            $filters, $fund->fund_cluster, $filters['from'].' to '.$filters['to']);
    }

    public function rpci(PhysicalCount $physicalCount, Request $request, ExcelReportService $excel): BinaryFileResponse
    {
        Gate::authorize('view', $physicalCount);
        abort_unless($physicalCount->document->type === 'RPCI', 404);
        $this->assertDocumentOffice($request->user(), $physicalCount->document->office_id);
        $physicalCount->load(['document.fund', 'items.item.unit']);
        $rows = $physicalCount->items->map(fn ($line) => [
            $line->item->stock_number, $line->item->name, $line->item->description, $line->item->unit?->name,
            (string) $line->recorded_quantity, (string) $line->counted_quantity,
            bcsub((string) $line->counted_quantity, (string) $line->recorded_quantity, 3), $line->remarks,
        ])->all();
        $doc = $physicalCount->document;

        return $excel->download('Report on the Physical Count of Inventories', ['Stock Number', 'Item', 'Description', 'Unit', 'Recorded Quantity', 'Counted Quantity', 'Variance', 'Remarks'], $rows,
            ['E' => '0.000', 'F' => '0.000', 'G' => '0.000;[Red]-0.000'], $doc->document_number.'.xlsx', 'Appendix 66', $doc, $request->user(),
            ['physical_count_id' => $physicalCount->id], $doc->fund?->fund_cluster ?? '', $physicalCount->count_date->format('Y-m-d'));
    }

    public function regspi(Request $request, PropertyRegistryQueryService $registries, ExcelReportService $excel): BinaryFileResponse
    {
        $filters = $this->registryRequest($request);
        Gate::authorize('viewAny', PropertyRecord::class);
        $filters = PdfOfficeFilter::restrict($filters, $request->user());
        $rows = $registries->regspiRows($filters)->map(fn ($row) => [
            $row['date'], $row['ics_number'], $row['rrsp_number'], $row['number'], $row['description'],
            $row['useful_life'], $row['issued'], $row['office'], $row['returned'], $row['returned_office'],
            $row['reissued'], $row['disposed'], $row['balance'], $row['amount'], $row['remarks'],
        ])->all();
        $fundCluster = isset($filters['fund_id']) ? Fund::withTrashed()->find($filters['fund_id'])?->fund_cluster ?? '' : '';

        return $excel->download('Registry of Semi-Expendable Property Issued', [
            'Date', 'ICS No.', 'RRSP No.', 'Semi-Property No.', 'Description', 'Useful Life', 'Issued Qty.', 'Issue Office',
            'Returned Qty.', 'Return Office', 'Re-issued Qty.', 'Disposed Qty.', 'Balance Qty.', 'Amount', 'Remarks',
        ], $rows, ['F' => '0', 'G' => '0.000', 'I' => '0.000', 'K' => '0.000', 'L' => '0.000', 'M' => '0.000', 'N' => '#,##0.00'],
            'regspi.xlsx', 'Annex A.4', new PropertyRecord, $request->user(), $filters, $fundCluster,
            ($filters['from'] ?? '').' to '.($filters['to'] ?? ''));
    }

    public function propertyCount(PhysicalCount $physicalCount, Request $request, PropertyReportDataService $data, ExcelReportService $excel): BinaryFileResponse
    {
        Gate::authorize('viewAny', PropertyRecord::class);
        $doc = $physicalCount->document()->with('fund')->firstOrFail();
        abort_unless(in_array($doc->type, ['RPCSP', 'RPCPPE'], true), 404);
        $this->assertDocumentOffice($request->user(), $doc->office_id);
        $rows = $data->physicalPropertyCount($physicalCount)->map(fn ($row) => [
            $row['number'], $row['description'], $row['unit'], $row['value'], $row['balance'], $row['count'],
            $row['shortage'], $row['overage'], $row['remarks'],
        ])->all();
        $ppe = $doc->type === 'RPCPPE';

        return $excel->download($ppe ? 'Report on the Physical Count of PPE' : 'Report on the Physical Count of Semi-Expendable Property',
            ['Property Number', 'Description', 'Unit', 'Unit Value', 'Balance per Card', 'Physical Count', 'Shortage', 'Overage', 'Remarks'],
            $rows, ['D' => '#,##0.00', 'E' => '0.000', 'F' => '0.000', 'G' => '0.000', 'H' => '0.000'],
            $doc->document_number.'.xlsx', $ppe ? 'Appendix 73' : 'Annex A.8', $doc, $request->user(),
            ['physical_count_id' => $physicalCount->id], $doc->fund?->fund_cluster ?? '', $physicalCount->count_date->format('Y-m-d'));
    }

    public function ppelc(PropertyRecord $propertyRecord, Request $request, PropertyReportDataService $data, ExcelReportService $excel): BinaryFileResponse
    {
        Gate::authorize('view', $propertyRecord);
        abort_unless($propertyRecord->classification === 'ppe', 404);
        $report = $data->ppeLedger($propertyRecord);
        $rows = $report['rows']->map(fn ($row) => [
            $row['date'], $row['reference'], $row['period_depreciation'], $row['accumulated_depreciation'],
            $row['residual_value'], $row['carrying_amount'],
        ])->all();

        return $excel->download('PPE Ledger Card', ['Period', 'Document', 'Depreciation Net', 'Accumulated Depreciation', 'Residual Value', 'Carrying Amount'], $rows,
            ['C' => '#,##0.00;[Red]-#,##0.00', 'D' => '#,##0.00', 'E' => '#,##0.00', 'F' => '#,##0.00'],
            'ppelc-'.$propertyRecord->property_number.'.xlsx', 'PPELC', $propertyRecord, $request->user(),
            ['property_record_id' => $propertyRecord->id], $propertyRecord->fund?->fund_cluster ?? '', 'All periods');
    }

    public function depreciationSchedule(Request $request, DepreciationScheduleService $schedule, ExcelReportService $excel): BinaryFileResponse
    {
        Gate::authorize('viewAny', PropertyRecord::class);
        abort_if($request->user()->hasAnyRole(Roles::requesterRoles()), 403);
        $period = $request->validate(['period' => ['required', 'date_format:Y-m']])['period'];
        $rows = $schedule->all(CarbonImmutable::createFromFormat('!Y-m', $period))->map(fn ($row) => [
            $row['record']->property_number, $row['record']->item?->name,
            $row['formula'] ?? '', $row['net'], $row['record']->residual_value ?? '',
        ])->all();

        return $excel->download('PPE Depreciation Schedule', ['Property Number', 'Item', 'Formula Estimate', 'Net Posted', 'Residual Value'], $rows,
            ['C' => '#,##0.00', 'D' => '#,##0.00', 'E' => '#,##0.00'], 'depreciation-schedule-'.$period.'.xlsx', 'Depreciation Schedule',
            new PropertyRecord, $request->user(), ['period' => $period], '', $period);
    }

    private function ledgerRequest(Request $request): array
    {
        $filters = $request->validate([
            'fund_id' => ['required', 'integer', Rule::exists('funds', 'id')],
            'item_id' => ['required', 'integer', Rule::exists('items', 'id')],
            'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        Gate::authorize('viewAny', \App\Models\Ris::class);
        abort_if($request->user()->hasAnyRole(Roles::requesterRoles()), 403);
        return $filters;
    }

    private function rsmiRequest(Request $request): array
    {
        $filters = $request->validate([
            'fund_id' => ['required', 'integer', Rule::exists('funds', 'id')],
            'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        Gate::authorize('viewAny', \App\Models\Ris::class);
        abort_if($request->user()->hasAnyRole(Roles::requesterRoles()), 403);
        return $filters;
    }

    private function registryRequest(Request $request): array
    {
        return $request->validate([
            'fund_id' => ['nullable', 'integer', 'exists:funds,id'], 'office_id' => ['nullable', 'integer', 'exists:offices,id'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
    }

    private function assertDocumentOffice(User $user, int $officeId): void
    {
        if (! $user->hasAnyRole(Roles::requesterRoles())) return;
        abort_unless($user->employee && (int) $user->employee->office_id === $officeId
            && $user->employee->office()->whereNull('deleted_at')->exists(), 403);
    }
}
