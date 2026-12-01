<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class StockMovement extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = ['document_id', 'item_id', 'fund_id', 'iar_item_id', 'ris_item_id', 'quantity', 'unit_cost', 'movement_date', 'reverses_movement_id'];

    protected function casts(): array
    {
        return ['movement_date' => 'date'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class)->withTrashed();
    }

    public function reversedMovement(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_movement_id')->withTrashed();
    }

    public function iarItem(): BelongsTo
    {
        return $this->belongsTo(IarItem::class);
    }

    public function risItem(): BelongsTo
    {
        return $this->belongsTo(RisItem::class);
    }

    public function receiptAllocations(): HasMany
    {
        return $this->hasMany(StockAllocation::class, 'receipt_movement_id');
    }

    public function issueAllocations(): HasMany
    {
        return $this->hasMany(StockAllocation::class, 'issue_movement_id');
    }
}
