<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

class PropertyRecord extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            if ($record->isDirty(['available_for_use_date', 'depreciation_activated_by_user_id', 'useful_life_months', 'residual_value', 'acquisition_cost', 'acquisition_date', 'classification', 'fund_id', 'item_id'])
                && ($record->getRawOriginal('available_for_use_date') !== null
                    || self::withTrashed()->whereKey($record->getKey())->whereNotNull('available_for_use_date')->exists())) {
                throw new LogicException('Activated depreciation estimates cannot be changed without a reviewed adjustment.');
            }
        });
        static::forceDeleting(function (): void {
            throw new LogicException('Property records cannot be permanently deleted.');
        });
    }

    protected $fillable = ['item_id', 'fund_id', 'iar_item_id', 'property_number', 'classification', 'acquisition_date', 'available_for_use_date', 'depreciation_activated_by_user_id', 'acquisition_cost', 'useful_life_months', 'residual_value', 'status'];

    protected function casts(): array
    {
        return [
            'acquisition_date' => 'date',
            'available_for_use_date' => 'date',
            'acquisition_cost' => 'decimal:2',
            'residual_value' => 'decimal:2',
        ];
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

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(PropertyAssignment::class)->latestOfMany();
    }

    public function propertyCountItems(): HasMany
    {
        return $this->hasMany(PropertyPhysicalCountItem::class);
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
