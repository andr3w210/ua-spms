<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PhysicalCount extends Model
{
    use HasFactory, ProtectsDocumentRecords, RecordsActivity;

    protected $fillable = ['document_id', 'adjustment_document_id', 'submitted_by_user_id', 'count_date', 'remarks'];

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('document_id') : $this->document_id;

        return $id === null ? null : (int) $id;
    }

    protected function casts(): array
    {
        return ['count_date' => 'date'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function adjustmentDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'adjustment_document_id')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PhysicalCountItem::class);
    }

    public function propertyItems(): HasMany
    {
        return $this->hasMany(PropertyPhysicalCountItem::class);
    }

    public function ppeSurpluses(): HasMany
    {
        return $this->hasMany(PpeCountSurplus::class);
    }
}
