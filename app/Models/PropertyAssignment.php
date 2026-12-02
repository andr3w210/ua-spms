<?php

namespace App\Models;

use App\Models\Concerns\ProtectsDocumentRecords;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PropertyAssignment extends Model
{
    use HasFactory, ProtectsDocumentRecords, RecordsActivity;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Custody history cannot be modified.');
        });
        static::deleting(function (): void {
            throw new LogicException('Custody history cannot be deleted.');
        });
    }

    protected $fillable = ['property_record_id', 'employee_id', 'office_id', 'document_id', 'assigned_at', 'ended_at', 'custody_state'];

    protected function documentIdForGuard(bool $original): ?int
    {
        $id = $original ? $this->getRawOriginal('document_id') : $this->document_id;

        return $id === null ? null : (int) $id;
    }

    protected function casts(): array
    {
        return ['assigned_at' => 'date', 'ended_at' => 'date'];
    }

    public function propertyRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyRecord::class)->withTrashed();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class)->withTrashed();
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }
}
