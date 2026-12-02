<?php

namespace App\Services;

use App\Models\StockMovement;
use Illuminate\Support\Collection;
use LogicException;

class InventoryReportService
{
    public function ledger(int $fundId, int $itemId, string $from, string $to): array
    {
        $movements = StockMovement::where('fund_id', $fundId)->where('item_id', $itemId)
            ->whereDate('movement_date', '<=', $to)
            ->with(['document', 'issueAllocations', 'reversedMovement.issueAllocations'])
            ->orderBy('movement_date')->orderBy('id')->get();
        $quantity = '0.000';
        $value = '0.00';
        $openingQuantity = '0.000';
        $openingValue = '0.00';
        $entries = [];
        foreach ($movements as $movement) {
            $amount = $this->movementValue($movement);
            $quantity = bcadd($quantity, (string) $movement->quantity, 3);
            $value = bcadd($value, $amount, 2);
            if ($movement->movement_date->format('Y-m-d') < $from) {
                $openingQuantity = $quantity;
                $openingValue = $value;
            } else {
                $entries[] = ['movement' => $movement, 'amount' => $amount, 'balance_quantity' => $quantity, 'balance_value' => $value];
            }
        }

        return [
            'opening_quantity' => $openingQuantity, 'opening_value' => $openingValue,
            'entries' => $entries, 'closing_quantity' => $quantity, 'closing_value' => $value,
        ];
    }

    public function rsmi(int $fundId, string $from, string $to): Collection
    {
        $movements = StockMovement::where('fund_id', $fundId)->whereDate('movement_date', '>=', $from)->whereDate('movement_date', '<=', $to)
            ->with(['document.office', 'item.chartOfAccount', 'item.unit', 'issueAllocations', 'reversedMovement.document', 'reversedMovement.issueAllocations'])
            ->orderBy('movement_date')->orderBy('id')->get();
        $groups = [];
        foreach ($movements as $movement) {
            $original = $movement->reversedMovement;
            $isIssue = $movement->document->type === 'RIS' && bccomp((string) $movement->quantity, '0', 3) < 0;
            $isIssueReversal = $movement->document->type === 'REV' && $original
                && $original->document->type === 'RIS' && bccomp((string) $original->quantity, '0', 3) < 0;
            if (! $isIssue && ! $isIssueReversal) {
                continue;
            }
            $key = $movement->document->office_id.':'.$movement->item_id;
            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'office' => $movement->document->office, 'item' => $movement->item,
                    'quantity' => '0.000', 'amount' => '0.00',
                ];
            }
            $groups[$key]['quantity'] = bcsub($groups[$key]['quantity'], (string) $movement->quantity, 3);
            $groups[$key]['amount'] = bcsub($groups[$key]['amount'], $this->movementValue($movement), 2);
        }

        return collect(array_values($groups));
    }

    public function rsmiEntries(int $fundId, string $from, string $to): Collection
    {
        $movements = StockMovement::where('fund_id', $fundId)
            ->whereDate('movement_date', '>=', $from)
            ->whereDate('movement_date', '<=', $to)
            ->with([
                'document.office', 'item.chartOfAccount', 'item.unit',
                'issueAllocations.receipt', 'reversedMovement.document',
                'reversedMovement.issueAllocations.receipt',
            ])
            ->orderBy('movement_date')->orderBy('id')->get();

        return $movements->filter(function (StockMovement $movement): bool {
            $original = $movement->reversedMovement;
            $isIssue = $movement->document->type === 'RIS' && bccomp((string) $movement->quantity, '0', 3) < 0;
            $isIssueReversal = $movement->document->type === 'REV' && $original
                && $original->document->type === 'RIS' && bccomp((string) $original->quantity, '0', 3) < 0;

            return $isIssue || $isIssueReversal;
        })->map(function (StockMovement $movement): array {
            return [
                'movement' => $movement,
                'document' => $movement->document,
                'item' => $movement->item,
                'quantity' => bcsub('0', (string) $movement->quantity, 3),
                'amount' => bcsub('0', $this->movementValue($movement), 2),
            ];
        })->values();
    }

    private function movementValue(StockMovement $movement): string
    {
        if ($movement->reverses_movement_id !== null) {
            if (! $movement->reversedMovement) {
                throw new LogicException('A reversed movement is missing its original.');
            }

            return bcsub('0', $this->movementValue($movement->reversedMovement), 2);
        }
        if (bccomp((string) $movement->quantity, '0', 3) > 0) {
            if ($movement->unit_cost === null || $movement->amount === null) {
                throw new LogicException('A receipt movement has no cost or value and requires reconciliation.');
            }

            return bcadd((string) $movement->amount, '0', 2);
        }
        $amount = '0.00';
        $allocated = '0.000';
        foreach ($movement->issueAllocations as $allocation) {
            if ($allocation->amount === null) {
                throw new LogicException('A FIFO allocation has no recorded value and requires reconciliation.');
            }
            $amount = bcadd($amount, (string) $allocation->amount, 2);
            $allocated = bcadd($allocated, (string) $allocation->quantity, 3);
        }
        if (bccomp($allocated, bcsub('0', (string) $movement->quantity, 3), 3) !== 0) {
            throw new LogicException('An issue movement does not reconcile with its FIFO allocations.');
        }

        return bcsub('0', $amount, 2);
    }
}
