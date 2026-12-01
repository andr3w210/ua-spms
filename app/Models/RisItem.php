<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RisItem extends Model
{
    use HasFactory, ProtectsDocumentRecords, RecordsActivity;

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('ris_id') : $this->ris_id;
        $documentId = $id === null ? null : Ris::whereKey($id)->value('document_id');

        return $documentId === null ? null : (int) $documentId;
    }

    protected $fillable = ['ris_id', 'item_id', 'quantity_requested', 'quantity_issued'];

    public function ris(): BelongsTo
    {
        return $this->belongsTo(Ris::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }
}
