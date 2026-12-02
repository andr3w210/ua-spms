<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

class Document extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected static function booted(): void
    {
        static::updating(function (self $document): void {
            if ($document->isPostedRecord()) {
                throw new LogicException('Posted documents cannot be modified; create a reversal instead.');
            }
        });
        static::deleting(function (self $document): void {
            if ($document->isForceDeleting()) {
                throw new LogicException('Documents cannot be permanently deleted.');
            }
            if ($document->isPostedRecord()) {
                throw new LogicException('Posted documents cannot be deleted; create a reversal instead.');
            }
        });
    }

    private function isPostedRecord(): bool
    {
        if ($this->getRawOriginal('posted_at') !== null || $this->getRawOriginal('status') === 'posted') {
            return true;
        }

        return static::withTrashed()->whereKey($this->getKey())
            ->where(fn ($query) => $query->whereNotNull('posted_at')->orWhere('status', 'posted'))->exists();
    }

    protected $fillable = ['type', 'document_number', 'document_date', 'fund_id', 'office_id', 'entity_name', 'fund_cluster', 'responsibility_center_code', 'status', 'posted_at', 'reverses_document_id', 'reversal_reason', 'created_by'];

    protected function casts(): array
    {
        return ['document_date' => 'date', 'posted_at' => 'datetime'];
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class)->withTrashed();
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reversedDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_document_id')->withTrashed();
    }

    public function reversals(): HasMany
    {
        return $this->hasMany(self::class, 'reverses_document_id');
    }

    public function signatories(): HasMany
    {
        return $this->hasMany(DocumentSignatory::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function iar(): HasOne
    {
        return $this->hasOne(Iar::class);
    }

    public function purchaseOrder(): HasOne
    {
        return $this->hasOne(PurchaseOrder::class);
    }

    public function ris(): HasOne
    {
        return $this->hasOne(Ris::class);
    }

    public function propertyAssignments(): HasMany
    {
        return $this->hasMany(PropertyAssignment::class);
    }

    public function propertyDocumentItems(): HasMany
    {
        return $this->hasMany(PropertyDocumentItem::class);
    }

    public function propertyTransfers(): HasMany
    {
        return $this->hasMany(PropertyTransfer::class);
    }

    public function disposal(): HasOne
    {
        return $this->hasOne(Disposal::class);
    }

    public function lossReport(): HasOne
    {
        return $this->hasOne(LossReport::class);
    }

    public function wasteItems(): HasMany
    {
        return $this->hasMany(WasteItem::class);
    }

    public function physicalCount(): HasOne
    {
        return $this->hasOne(PhysicalCount::class);
    }
}
