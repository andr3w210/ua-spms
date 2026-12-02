<?php

namespace App\Services\Pdf;

use App\Models\Fund;
use App\Models\Item;
use App\Models\PhysicalCount;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InventoryReportService;
use App\Support\Pdf\PdfFormStatus;
use App\Support\Pdf\PdfNumberFormatter;
use App\Support\Pdf\PdfPagination;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

class InventoryReportPdfService
{
    public function __construct(
        private FormPdfService $pdf,
        private InventoryReportService $reports,
    ) {}

    public function stockCard(
        Fund $fund,
        Item $item,
        array $ledger,
        string $from,
        string $to,
        User $actor,
    ): Response {
        $entries = $this->ledgerRows($ledger, false);
        $data = [
            'entityName' => $this->entityName(),
            'fund' => $fund,
            'item' => $item->loadMissing('unit'),
            'reorderPoint' => bccomp((string) $item->reorder_level, '0', 3) > 0
                ? PdfNumberFormatter::quantity((string) $item->reorder_level)
                : '',
            'openingQuantity' => PdfNumberFormatter::quantity($ledger['opening_quantity']),
            'closingQuantity' => PdfNumberFormatter::quantity($ledger['closing_quantity']),
            'pages' => PdfPagination::pages($entries, 30),
            'from' => $from,
            'to' => $to,
        ];

        return $this->pdf->download(
            'pdf.forms.stock-card',
            $data,
            'stock-card-item-'.$item->id.'.pdf',
            'Appendix 58',
            $item,
            $actor,
            ['fund_id' => $fund->id, 'item_id' => $item->id, 'from' => $from, 'to' => $to],
        );
    }

    public function suppliesLedger(
        Fund $fund,
        Item $item,
        array $ledger,
        string $from,
        string $to,
        User $actor,
    ): Response {
        $entries = $this->ledgerRows($ledger, true);
        $data = [
            'entityName' => $this->entityName(),
            'fund' => $fund,
            'item' => $item->loadMissing('unit'),
            'reorderPoint' => bccomp((string) $item->reorder_level, '0', 3) > 0
                ? PdfNumberFormatter::quantity((string) $item->reorder_level)
                : '',
            'openingQuantity' => PdfNumberFormatter::quantity($ledger['opening_quantity']),
            'openingValue' => PdfNumberFormatter::money($ledger['opening_value']),
            'closingQuantity' => PdfNumberFormatter::quantity($ledger['closing_quantity']),
            'closingValue' => PdfNumberFormatter::money($ledger['closing_value']),
            'pages' => PdfPagination::pages($entries, 30),
            'from' => $from,
            'to' => $to,
        ];

        return $this->pdf->download(
            'pdf.forms.supplies-ledger',
            $data,
            'supplies-ledger-item-'.$item->id.'.pdf',
            'Appendix 57',
            $item,
            $actor,
            ['fund_id' => $fund->id, 'item_id' => $item->id, 'from' => $from, 'to' => $to],
        );
    }

    public function rsmi(Fund $fund, string $from, string $to, User $actor): Response
    {
        $entries = $this->reports->rsmiEntries($fund->id, $from, $to);
        $recapitulation = $this->rsmiRecapitulation($entries);
        $recapitulationTotal = $entries->reduce(
            fn (string $total, array $entry): string => bcadd($total, $entry['amount'], 2),
            '0.00',
        );
        $detailPages = PdfPagination::pages($entries->map(fn (array $entry): array => [
            'ris_number' => $entry['document']->document_number,
            'responsibility_center_code' => $entry['document']->responsibility_center_code,
            'stock_number' => $entry['item']->stock_number,
            'item' => $entry['item']->description ?: $entry['item']->name,
            'unit' => $entry['item']->unit?->name,
            'quantity' => PdfNumberFormatter::quantity($entry['quantity']),
            'unit_cost' => $this->unitCost($entry['movement']),
            'amount' => PdfNumberFormatter::money($entry['amount']),
        ])->all(), 22);
        $needsRecapitulationPages = count($recapitulation) > 15 || count($detailPages) > 1;
        if ($needsRecapitulationPages) {
            $recapitulationPages = array_chunk($recapitulation, 30);
            $totalPages = count($detailPages) + count($recapitulationPages);
            $pages = [];
            foreach ($detailPages as $index => $page) {
                $pages[] = [
                    ...$page,
                    'page' => $index + 1,
                    'pages' => $totalPages,
                    'is_last' => false,
                    'is_recap_page' => false,
                ];
            }
            foreach ($recapitulationPages as $index => $rows) {
                $pageNumber = count($detailPages) + $index + 1;
                $pages[] = [
                    'rows' => $rows,
                    'page' => $pageNumber,
                    'pages' => $totalPages,
                    'is_last' => $pageNumber === $totalPages,
                    'is_recap_page' => true,
                ];
            }
        } else {
            $pages = array_map(fn (array $page): array => [...$page, 'is_recap_page' => false], $detailPages);
        }
        $data = [
            'entityName' => $this->entityName(),
            'fund' => $fund,
            'from' => $from,
            'to' => $to,
            'dateLabel' => $from === $to ? $from : $from.' to '.$to,
            'pages' => $pages,
            'recapitulation' => $recapitulation,
            'recapitulationTotal' => PdfNumberFormatter::money($recapitulationTotal),
        ];

        return $this->pdf->download(
            'pdf.forms.rsmi',
            $data,
            'rsmi-'.$from.'-'.$to.'.pdf',
            'Appendix 64',
            $fund,
            $actor,
            ['fund_id' => $fund->id, 'from' => $from, 'to' => $to],
        );
    }

    public function rpci(PhysicalCount $count, User $actor): Response
    {
        $count->load([
            'document.fund', 'document.reversals', 'document.signatories',
            'items.item.unit',
        ]);
        $document = $count->document;
        $entityName = $this->entityName();
        $data = [
            'document' => $document,
            'entityName' => $entityName,
            'countDate' => $count->count_date->format('Y-m-d'),
            'pages' => PdfPagination::pages($count->items->map(fn ($line): array => [
                'article' => $line->item->name,
                'description' => $line->item->description,
                'stock_number' => $line->item->stock_number,
                'unit' => $line->item->unit?->name,
                'unit_value' => $line->adjustment_unit_cost !== null
                    ? PdfNumberFormatter::money((string) $line->adjustment_unit_cost)
                    : '',
                'recorded' => PdfNumberFormatter::quantity((string) $line->recorded_quantity),
                'counted' => PdfNumberFormatter::quantity((string) $line->counted_quantity),
                'variance' => PdfNumberFormatter::quantity(
                    bcsub((string) $line->counted_quantity, (string) $line->recorded_quantity, 3),
                ),
                'variance_value' => '',
                'remarks' => $line->remarks,
            ])->all(), 22),
            'countedBy' => $document->signatories->firstWhere('role', 'counted_by'),
            'approvedBy' => $document->signatories->firstWhere('role', 'approved_by'),
            'watermark' => PdfFormStatus::watermark($document->status, $document->reversals->isNotEmpty()),
        ];

        return $this->pdf->download(
            'pdf.forms.rpci',
            $data,
            $document->document_number.'.pdf',
            'Appendix 66',
            $document,
            $actor,
            ['physical_count_id' => $count->id],
            'A4',
            'landscape',
        );
    }

    private function ledgerRows(array $ledger, bool $showValues): array
    {
        return collect($ledger['entries'])->map(function (array $entry) use ($showValues): array {
            $movement = $entry['movement'];
            $movement->loadMissing([
                'document.office', 'issueAllocations.receipt',
                'reversedMovement.document', 'reversedMovement.issueAllocations.receipt',
            ]);
            $quantity = (string) $movement->quantity;
            $isReceipt = bccomp($quantity, '0', 3) > 0;
            $row = [
                'date' => $movement->movement_date->format('Y-m-d'),
                'reference' => $movement->document->document_number,
                'receipt_quantity' => $isReceipt ? PdfNumberFormatter::quantity($quantity) : '',
                'issue_quantity' => $isReceipt ? '' : PdfNumberFormatter::quantity(bcsub('0', $quantity, 3)),
                'office' => $isReceipt ? '' : $movement->document->office?->name,
                'balance_quantity' => PdfNumberFormatter::quantity($entry['balance_quantity']),
                'days_to_consume' => '',
            ];

            if ($showValues) {
                $amount = $isReceipt
                    ? (string) $entry['amount']
                    : bcsub('0', (string) $entry['amount'], 2);
                $row += [
                    'receipt_unit_cost' => $isReceipt ? $this->unitCost($movement) : '',
                    'receipt_total_cost' => $isReceipt ? PdfNumberFormatter::money($amount) : '',
                    'issue_unit_cost' => $isReceipt ? '' : $this->unitCost($movement),
                    'issue_total_cost' => $isReceipt ? '' : PdfNumberFormatter::money($amount),
                    'balance_unit_cost' => '',
                    'balance_total_cost' => PdfNumberFormatter::money($entry['balance_value']),
                ];
            }

            return $row;
        })->all();
    }

    private function unitCost(StockMovement $movement): string
    {
        if ($movement->unit_cost !== null) {
            return PdfNumberFormatter::money((string) $movement->unit_cost);
        }

        if ($movement->reversedMovement?->unit_cost !== null) {
            return PdfNumberFormatter::money((string) $movement->reversedMovement->unit_cost);
        }

        $allocations = $movement->issueAllocations;
        if ($allocations->isEmpty() && $movement->reversedMovement) {
            $allocations = $movement->reversedMovement->issueAllocations;
        }

        $costs = $allocations->map(fn ($allocation) => $allocation->receipt?->unit_cost)
            ->filter(fn ($cost) => $cost !== null)
            ->unique()
            ->values();

        return $costs->count() === 1 ? PdfNumberFormatter::money((string) $costs->first()) : '';
    }

    private function rsmiRecapitulation(Collection $entries): array
    {
        $groups = [];
        foreach ($entries as $entry) {
            $item = $entry['item'];
            $id = $item->id;
            $groups[$id] ??= [
                'stock_number' => $item->stock_number,
                'quantity' => '0.000',
                'total_cost' => '0.00',
                'unit_costs' => [],
                'uacs_object_code' => $item->chartOfAccount?->code,
            ];
            $groups[$id]['quantity'] = bcadd($groups[$id]['quantity'], $entry['quantity'], 3);
            $groups[$id]['total_cost'] = bcadd($groups[$id]['total_cost'], $entry['amount'], 2);
            if ($unitCost = $this->unitCost($entry['movement'])) {
                $groups[$id]['unit_costs'][] = $unitCost;
            }
        }

        return array_map(function (array $row): array {
            $unitCosts = array_values(array_unique($row['unit_costs']));
            unset($row['unit_costs']);

            return [
                ...$row,
                'quantity' => PdfNumberFormatter::quantity($row['quantity']),
                'unit_cost' => count($unitCosts) === 1 ? $unitCosts[0] : '',
                'total_cost' => PdfNumberFormatter::money($row['total_cost']),
            ];
        }, array_values($groups));
    }

    private function entityName(): string
    {
        $value = Setting::where('key', 'entity_name')->value('value');

        return is_string($value) ? $value : '';
    }
}
