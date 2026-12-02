<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisposalAccountingEntry extends Model
{
    use ProtectsDocumentRecords, RecordsActivity;

    protected $fillable = ['document_id', 'disposal_item_id', 'disposal_date', 'amount', 'evidence'];

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('document_id') : $this->document_id;

        return $id === null ? null : (int) $id;
    }

    protected function casts(): array
    {
        return ['disposal_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }
}
