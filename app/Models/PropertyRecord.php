<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PropertyRecord extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = ['item_id', 'fund_id', 'iar_item_id', 'property_number', 'classification', 'acquisition_date', 'acquisition_cost', 'useful_life_months', 'residual_value', 'status'];

    protected function casts(): array
    {
        return ['acquisition_date' => 'date'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class)->withTrashed();
    }

    public function iarItem(): BelongsTo
    {
        return $this->belongsTo(IarItem::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(PropertyAssignment::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(PropertyTransfer::class);
    }

    public function disposalItems(): HasMany
    {
        return $this->hasMany(DisposalItem::class);
    }

    public function physicalCountItems(): HasMany
    {
        return $this->hasMany(PhysicalCountItem::class);
    }

    public function depreciationEntries(): HasMany
    {
        return $this->hasMany(DepreciationEntry::class);
    }
}
