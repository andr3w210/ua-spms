<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Item extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = ['category_id', 'unit_id', 'chart_of_account_id', 'stock_number', 'name', 'description', 'reorder_level'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withTrashed();
    }

    public function chartOfAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class)->withTrashed();
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function propertyRecords(): HasMany
    {
        return $this->hasMany(PropertyRecord::class);
    }

    public function iarItems(): HasMany
    {
        return $this->hasMany(IarItem::class);
    }

    public function risItems(): HasMany
    {
        return $this->hasMany(RisItem::class);
    }

    public function physicalCountItems(): HasMany
    {
        return $this->hasMany(PhysicalCountItem::class);
    }
}
