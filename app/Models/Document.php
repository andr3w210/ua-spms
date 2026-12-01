<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Document extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = ['type', 'document_number', 'document_date', 'fund_id', 'office_id', 'entity_name', 'fund_cluster', 'responsibility_center_code', 'status', 'posted_at', 'reverses_document_id', 'created_by'];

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

    public function propertyTransfers(): HasMany
    {
        return $this->hasMany(PropertyTransfer::class);
    }

    public function disposal(): HasOne
    {
        return $this->hasOne(Disposal::class);
    }

    public function physicalCount(): HasOne
    {
        return $this->hasOne(PhysicalCount::class);
    }
}
