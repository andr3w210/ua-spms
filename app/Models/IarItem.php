<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class IarItem extends Model
{
    use HasFactory, ProtectsDocumentRecords, RecordsActivity;

    protected static function booted(): void
    {
        static::creating(function (self $line): void {
            if ($line->purchase_order_item_id === null) {
                throw new LogicException('New IAR lines must reference a purchase order line.');
            }
            $iar = Iar::findOrFail($line->iar_id);
            $poLine = PurchaseOrderItem::findOrFail($line->purchase_order_item_id);
            if ((int) $iar->purchase_order_id !== (int) $poLine->purchase_order_id) {
                throw new LogicException('The IAR line must belong to the IAR purchase order.');
            }
        });
    }

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('iar_id') : $this->iar_id;
        $documentId = $id === null ? null : Iar::whereKey($id)->value('document_id');

        return $documentId === null ? null : (int) $documentId;
    }

    protected $fillable = ['iar_id', 'item_id', 'purchase_order_item_id', 'quantity', 'unit_cost', 'received_before'];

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
