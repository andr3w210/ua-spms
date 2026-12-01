<?php

namespace App\Models;

use App\Enums\ItemKind;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassificationMapping extends Model
{
    use HasFactory, RecordsActivity;

    protected $fillable = ['category_id', 'chart_of_account_id', 'classification'];

    protected function casts(): array
    {
        return ['classification' => ItemKind::class];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function chartOfAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class)->withTrashed();
    }
}
