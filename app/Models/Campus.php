<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Campus extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = ['name', 'address'];

    public function offices(): HasMany
    {
        return $this->hasMany(Office::class);
    }
}
