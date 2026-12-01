<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAllocation extends Model
{
    use HasFactory, RecordsActivity;

    protected $fillable = ['receipt_movement_id', 'issue_movement_id', 'quantity'];

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'receipt_movement_id')->withTrashed();
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'issue_movement_id')->withTrashed();
    }
}
