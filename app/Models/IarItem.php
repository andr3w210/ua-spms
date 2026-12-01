<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IarItem extends Model
{
    use HasFactory, RecordsActivity;

    protected $fillable = ['iar_id', 'item_id', 'purchase_order_item_id', 'quantity', 'unit_cost'];

    public function iar(): BelongsTo
    {
        return $this->belongsTo(Iar::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function propertyRecords(): HasMany
    {
        return $this->hasMany(PropertyRecord::class);
    }
}
