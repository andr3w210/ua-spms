<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisposalInspection extends Model
{
    use ProtectsDocumentRecords, RecordsActivity;

    protected $fillable = ['disposal_id', 'employee_id', 'findings'];

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('disposal_id') : $this->disposal_id;

        return $id === null ? null : Disposal::findOrFail($id)->document_id;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}
