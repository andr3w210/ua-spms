<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Fund;
use App\Models\Item;
use App\Models\StockAllocation;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Activitylog\Support\CauserResolver;

class StockService
{
    /**
     * Lock all funds and items before reading or writing stock, in a consistent order.
     * Call inside the same transaction that posts the document.
     */
    public function lockStock(int $fundId, array $itemIds): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Stock locks require a transaction.');
        }

        Fund::withTrashed()->whereKey($fundId)->lockForUpdate()->firstOrFail();
        $ids = array_values(array_unique($itemIds));
        sort($ids, SORT_NUMERIC);
        $items = Item::withTrashed()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
        if ($items->count() !== count($ids)) {
            throw new LogicException('A stock item no longer exists.');
        }
    }

    /**
     * @return Collection<int, StockMovement>
     */
    public function movementsForUpdate(int $fundId, int $itemId, string $date): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Stock reads require a transaction.');
        }

        $movements = StockMovement::where('fund_id', $fundId)->where('item_id', $itemId)
            ->orderBy('movement_date')->orderBy('id')->lockForUpdate()->get();
        if ($movements->contains(fn (StockMovement $movement) => $movement->movement_date->format('Y-m-d') > $date)) {
            throw ValidationException::withMessages(['document_date' => 'The date precedes an existing stock movement for this item and fund.']);
        }

        return $movements;
    }

    public function receive(Document $document, int $itemId, string $quantity, string $unitCost, ?int $iarItemId = null, ?string $amount = null): StockMovement
    {
        $this->requireActor();

        return DB::transaction(function () use ($document, $itemId, $quantity, $unitCost, $iarItemId, $amount): StockMovement {
            $this->requireQuantity($quantity);
            if (! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $unitCost)) {
                throw ValidationException::withMessages(['unit_cost' => 'A valid nonnegative unit cost is required.']);
            }
            $amount ??= bcadd(bcmul($quantity, $unitCost, 5), '0.005', 2);
            if (! preg_match('/^\d{1,16}(?:\.\d{1,2})?$/', $amount)) {
                throw ValidationException::withMessages(['amount' => 'The receipt value exceeds the supported range.']);
            }
            $this->lockStock($document->fund_id, [$itemId]);
            $history = $this->movementsForUpdate($document->fund_id, $itemId, $document->document_date->format('Y-m-d'));
            $balance = '0.000';
            foreach ($history as $movement) {
                $balance = bcadd($balance, (string) $movement->quantity, 3);
            }
            if (bccomp($balance, '0', 3) < 0) {
                throw new LogicException('The recorded stock balance is negative and requires reconciliation.');
            }

            return StockMovement::create([
                'document_id' => $document->id, 'fund_id' => $document->fund_id, 'item_id' => $itemId,
                'iar_item_id' => $iarItemId, 'quantity' => $quantity, 'unit_cost' => $unitCost, 'amount' => $amount,
                'movement_date' => $document->document_date,
            ]);
        });
    }

    public function issue(Document $document, int $itemId, string $quantity, ?int $risItemId = null): StockMovement
    {
        $this->requireActor();

        return DB::transaction(function () use ($document, $itemId, $quantity, $risItemId): StockMovement {
            $this->requireQuantity($quantity);
            $this->lockStock($document->fund_id, [$itemId]);
            $movements = $this->movementsForUpdate($document->fund_id, $itemId, $document->document_date->format('Y-m-d'));
            $reversedIds = array_map('intval', $movements->pluck('reverses_movement_id')->filter()->all());
            $receipts = $movements->filter(fn (StockMovement $movement) => bccomp((string) $movement->quantity, '0', 3) > 0
                && $movement->reverses_movement_id === null && ! in_array((int) $movement->id, $reversedIds, true));
            $allocations = StockAllocation::whereIn('receipt_movement_id', $receipts->modelKeys())->lockForUpdate()->get();
            $remaining = $quantity;
            $lots = [];
            $lotBalance = '0.000';
            $movementBalance = '0.000';
            foreach ($movements as $movement) {
                $movementBalance = bcadd($movementBalance, (string) $movement->quantity, 3);
            }
            foreach ($receipts as $receipt) {
                if ($receipt->unit_cost === null || $receipt->amount === null) {
                    throw new LogicException('A receipt lot is missing its cost or value and requires reconciliation.');
                }
                $available = (string) $receipt->quantity;
                $consumed = '0.000';
                foreach ($allocations->where('receipt_movement_id', $receipt->id) as $allocation) {
                    if (! in_array((int) $allocation->issue_movement_id, $reversedIds, true)) {
                        if ($allocation->amount === null) {
                            throw new LogicException('A FIFO allocation has no recorded value and requires reconciliation.');
                        }
                        $available = bcsub($available, (string) $allocation->quantity, 3);
                        $consumed = bcadd($consumed, (string) $allocation->quantity, 3);
                    }
                }
                if (bccomp($available, '0', 3) < 0) {
                    throw new LogicException('Stock allocations exceed a receipt lot.');
                }
                $lotBalance = bcadd($lotBalance, $available, 3);
                $used = bccomp($available, $remaining, 3) < 0 ? $available : $remaining;
                if (bccomp($used, '0', 3) > 0) {
                    $before = $this->lotValue($consumed, (string) $receipt->quantity, (string) $receipt->amount);
                    $after = $this->lotValue(bcadd($consumed, $used, 3), (string) $receipt->quantity, (string) $receipt->amount);
                    $lots[] = [$receipt->id, $used, bcsub($after, $before, 2)];
                    $remaining = bcsub($remaining, $used, 3);
                }
            }
            if (bccomp($lotBalance, $movementBalance, 3) !== 0) {
                throw new LogicException('Stock movements do not reconcile with FIFO receipt lots.');
            }
            if (bccomp($remaining, '0', 3) > 0) {
                throw ValidationException::withMessages(['quantity' => 'Insufficient stock for this item and fund.']);
            }
            $movement = StockMovement::create([
                'document_id' => $document->id, 'fund_id' => $document->fund_id, 'item_id' => $itemId,
                'ris_item_id' => $risItemId, 'quantity' => bcsub('0', $quantity, 3),
                'movement_date' => $document->document_date,
            ]);
            foreach ($lots as [$receiptId, $used, $amount]) {
                StockAllocation::create(['receipt_movement_id' => $receiptId, 'issue_movement_id' => $movement->id, 'quantity' => $used, 'amount' => $amount]);
            }

            return $movement;
        });
    }

    private function requireActor(): void
    {
        if (! (app(CauserResolver::class)->resolve() instanceof User)) {
            throw new LogicException('A user is required to audit stock movements.');
        }
    }

    private function requireQuantity(string $quantity): void
    {
        if (! preg_match('/^\d{1,9}(?:\.\d{1,3})?$/', $quantity) || bccomp($quantity, '0', 3) <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be greater than zero, with at most three decimal places.']);
        }
    }

    private function lotValue(string $quantity, string $lotQuantity, string $lotAmount): string
    {
        $quantityUnits = bcmul($quantity, '1000', 0);
        $lotUnits = bcmul($lotQuantity, '1000', 0);
        $cents = bcmul($lotAmount, '100', 0);
        $numerator = bcadd(bcmul(bcmul($quantityUnits, $cents, 0), '2', 0), $lotUnits, 0);
        $roundedCents = bcdiv($numerator, bcmul($lotUnits, '2', 0), 0);

        return bcdiv($roundedCents, '100', 2);
    }
}
