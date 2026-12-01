<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Iar extends Model
{
    use HasFactory, RecordsActivity;

    protected $fillable = ['document_id', 'supplier_id', 'purchase_order_id', 'purchase_order_number', 'purchase_order_date', 'invoice_number', 'invoice_date'];

    protected function casts(): array
    {
        return ['purchase_order_date' => 'date', 'invoice_date' => 'date'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(IarItem::class);
    }
}
