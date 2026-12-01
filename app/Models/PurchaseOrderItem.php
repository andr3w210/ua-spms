<?php

namespace App\Models;

use App\Enums\ItemClassification;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrderItem extends Model
{
    use HasFactory, RecordsActivity;

    protected $fillable = ['purchase_order_id', 'line_number', 'item_id', 'unit_id', 'category_id', 'chart_of_account_id', 'source_stock_number', 'description', 'quantity', 'quantity_received', 'unit_cost', 'total', 'classification', 'classification_overridden'];

    protected function casts(): array
    {
        return ['classification' => ItemClassification::class, 'classification_overridden' => 'boolean', 'quantity' => 'decimal:3', 'quantity_received' => 'decimal:3', 'unit_cost' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class)->withTrashed();
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function chartOfAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class)->withTrashed();
    }

    public function iarItems(): HasMany
    {
        return $this->hasMany(IarItem::class);
    }
}
