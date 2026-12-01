<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Fund extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = ['code', 'name', 'fund_cluster'];

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function propertyRecords(): HasMany
    {
        return $this->hasMany(PropertyRecord::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
