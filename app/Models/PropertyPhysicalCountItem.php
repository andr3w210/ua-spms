<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertyPhysicalCountItem extends Model
{
    use ProtectsDocumentRecords, RecordsActivity;

    protected $fillable = ['physical_count_id', 'property_record_id', 'property_assignment_id', 'status_at_count', 'found', 'remarks'];

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('physical_count_id') : $this->physical_count_id;
        $documentId = $id === null ? null : PhysicalCount::whereKey($id)->value('document_id');

        return $documentId === null ? null : (int) $documentId;
    }

    protected function casts(): array
    {
        return ['found' => 'boolean'];
    }

    public function propertyRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyRecord::class)->withTrashed();
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(PropertyAssignment::class, 'property_assignment_id');
    }

    public function physicalCount(): BelongsTo
    {
        return $this->belongsTo(PhysicalCount::class);
    }
}
