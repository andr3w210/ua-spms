<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PpeCountSurplus extends Model
{
    use ProtectsDocumentRecords, RecordsActivity;

    protected $fillable = [
        'physical_count_id', 'item_id', 'custodian_id', 'acquisition_date',
        'valuation', 'valuation_basis', 'evidence', 'property_record_id',
    ];

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('physical_count_id') : $this->physical_count_id;
        $documentId = $id === null ? null : PhysicalCount::whereKey($id)->value('document_id');

        return $documentId === null ? null : (int) $documentId;
    }

    protected function casts(): array
    {
        return ['acquisition_date' => 'date', 'valuation' => 'decimal:2'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function custodian(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'custodian_id')->withTrashed();
    }

    public function propertyRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyRecord::class)->withTrashed();
    }
}
