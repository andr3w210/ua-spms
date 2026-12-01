<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Disposal extends Model
{
    use HasFactory, RecordsActivity;

    protected $fillable = ['document_id', 'approval_status', 'remarks'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(DisposalItem::class);
    }
}
