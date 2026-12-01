<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockAllocation extends Model
{
    use HasFactory, RecordsActivity;

    protected static function booted(): void
    {
        static::creating(function (self $allocation): void {
            $movement = StockMovement::withTrashed()->with('document')->find($allocation->issue_movement_id);
            if ($movement && ($movement->document->posted_at !== null || $movement->document->status === 'posted')) {
                throw new LogicException('Allocations cannot be added to a posted document.');
            }
        });
        static::updating(function (): void {
            throw new LogicException('Stock allocations cannot be modified.');
        });
        static::deleting(function (): void {
            throw new LogicException('Stock allocations cannot be deleted.');
        });
    }

    protected $fillable = ['receipt_movement_id', 'issue_movement_id', 'quantity', 'amount'];

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'receipt_movement_id')->withTrashed();
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'issue_movement_id')->withTrashed();
    }
}
