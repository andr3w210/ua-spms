<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = ['name', 'address', 'contact_details'];

    public function iars(): HasMany
    {
        return $this->hasMany(Iar::class);
    }
}
