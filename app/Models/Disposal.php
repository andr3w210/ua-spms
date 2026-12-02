<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Disposal extends Model
{
    use HasFactory, ProtectsDocumentRecords, RecordsActivity;

    protected $fillable = ['document_id', 'approval_status', 'remarks', 'reviewed_by_user_id', 'mode', 'mode_details', 'approved_on'];

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('document_id') : $this->document_id;

        return $id === null ? null : (int) $id;
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(DisposalItem::class);
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(DisposalInspection::class);
    }
}
