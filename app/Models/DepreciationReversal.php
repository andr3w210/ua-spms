<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class DepreciationReversal extends Model
{
    use ProtectsDocumentRecords, RecordsActivity;

    protected $fillable = ['depreciation_entry_id', 'document_id', 'amount'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Depreciation reversals are append-only.'));
        static::deleting(fn () => throw new LogicException('Depreciation reversals are append-only.'));
    }

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('document_id') : $this->document_id;

        return $id === null ? null : (int) $id;
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(DepreciationEntry::class, 'depreciation_entry_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }
}
