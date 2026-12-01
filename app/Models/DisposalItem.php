<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisposalItem extends Model
{
    use HasFactory, RecordsActivity;

    protected $fillable = ['disposal_id', 'property_record_id', 'condition', 'remarks'];

    public function disposal(): BelongsTo
    {
        return $this->belongsTo(Disposal::class);
    }

    public function propertyRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyRecord::class)->withTrashed();
    }
}
