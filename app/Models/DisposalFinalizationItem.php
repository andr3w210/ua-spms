<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisposalFinalizationItem extends Model
{
    use ProtectsDocumentRecords, RecordsActivity;

    protected $fillable = ['document_id', 'disposal_item_id', 'accounting_entry_id', 'reverses_item_id', 'month_depreciation', 'carrying_amount'];

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('document_id') : $this->document_id;

        return $id === null ? null : (int) $id;
    }

    protected function casts(): array
    {
        return ['month_depreciation' => 'decimal:2', 'carrying_amount' => 'decimal:2'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }
}
