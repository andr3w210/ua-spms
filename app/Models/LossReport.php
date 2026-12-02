<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LossReport extends Model
{
    use ProtectsDocumentRecords, RecordsActivity;

    protected $fillable = ['document_id', 'property_record_id', 'property_assignment_id', 'incident_type', 'circumstances', 'evidence_reference', 'status_before', 'approved_on'];

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('document_id') : $this->document_id;

        return $id === null ? null : (int) $id;
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function propertyRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyRecord::class)->withTrashed();
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(PropertyAssignment::class, 'property_assignment_id');
    }

    public function activeRelief(): HasOne
    {
        return $this->hasOne(AccountabilityRelief::class)
            ->whereHas('document', fn ($query) => $query->where('status', 'posted')->whereDoesntHave('reversals'));
    }
}
