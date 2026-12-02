<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = ['name', 'type', 'useful_life_months'];

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
