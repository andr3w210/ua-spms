<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

trait RecordsActivity
{
    use LogsActivity {
        buildChanges as protected buildBaseActivityChanges;
    }

    protected function buildChanges(string $processingEvent): array
    {
        $changes = $this->buildBaseActivityChanges($processingEvent);
        if ($changes === []) {
            return [];
        }

        return [
            'old' => $changes['old'] ?? null,
            'attributes' => $changes['attributes'] ?? null,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logExcept(['password', 'remember_token'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}
