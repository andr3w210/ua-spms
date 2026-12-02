<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisposalItem extends Model
{
    use HasFactory, ProtectsDocumentRecords, RecordsActivity;

    protected $fillable = ['disposal_id', 'property_record_id', 'condition', 'remarks', 'appraised_value', 'property_assignment_id', 'status_before', 'carrying_amount'];

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('disposal_id') : $this->disposal_id;

        return $id === null ? null : Disposal::findOrFail($id)->document_id;
    }

    protected function casts(): array
    {
        return ['appraised_value' => 'decimal:2', 'carrying_amount' => 'decimal:2'];
    }

    public function disposal(): BelongsTo
    {
        return $this->belongsTo(Disposal::class);
    }

    public function propertyRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyRecord::class)->withTrashed();
    }
}
