<?php

namespace App\Models;

use App\Enums\PurchaseOrderStatus;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseOrder extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = ['po_number', 'po_date', 'document_id', 'supplier_id', 'fund_id', 'created_by', 'mode_of_procurement', 'delivery_date', 'delivery_place', 'status'];

    protected function casts(): array
    {
        return ['po_date' => 'date', 'delivery_date' => 'date', 'status' => PurchaseOrderStatus::class];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function import(): HasOne
    {
        return $this->hasOne(PoImport::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function iars(): HasMany
    {
        return $this->hasMany(Iar::class);
    }
}
