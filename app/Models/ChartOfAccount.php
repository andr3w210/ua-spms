<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChartOfAccount extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = ['code', 'name'];

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
