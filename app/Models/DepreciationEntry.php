<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class DepreciationEntry extends Model
{
    use HasFactory, ProtectsDocumentRecords, RecordsActivity;

    protected $fillable = ['property_record_id', 'document_id', 'period', 'amount', 'revision'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Depreciation entries are append-only.'));
        static::deleting(fn () => throw new LogicException('Depreciation entries are append-only.'));
    }

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('document_id') : $this->document_id;

        return $id === null ? null : (int) $id;
    }

    protected function casts(): array
    {
        return ['period' => 'date', 'amount' => 'decimal:2'];
    }

    public function propertyRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyRecord::class)->withTrashed();
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(DepreciationReversal::class);
    }
}
