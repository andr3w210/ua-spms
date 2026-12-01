<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PhysicalCountItem extends Model
{
    use HasFactory, RecordsActivity;

    protected $fillable = ['physical_count_id', 'item_id', 'property_record_id', 'recorded_quantity', 'counted_quantity', 'remarks'];

    public function physicalCount(): BelongsTo
    {
        return $this->belongsTo(PhysicalCount::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function propertyRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyRecord::class)->withTrashed();
    }
}
