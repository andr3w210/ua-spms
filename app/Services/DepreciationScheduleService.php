<?php

namespace App\Services;

use App\Models\PropertyRecord;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class DepreciationScheduleService
{
    public function __construct(private StraightLineDepreciation $calculator) {}

    public function paginate(CarbonImmutable $period): array
    {
        $records = $this->query($period)->orderBy('property_number')->paginate(25)->withQueryString();
        $rows = $this->map($records->getCollection(), $period);
        return [$records, $rows];
    }

    public function all(CarbonImmutable $period): Collection
    {
        return $this->map($this->query($period)->orderBy('property_number')->get(), $period);
    }

    private function query(CarbonImmutable $period)
    {
        return PropertyRecord::query()->where('classification', 'ppe')
            ->where(fn ($query) => $query->whereNotNull('available_for_use_date')
                ->orWhereHas('depreciationEntries', fn ($query) => $query->whereDate('period', $period->toDateString())))
            ->with(['item', 'fund', 'depreciationEntries' => fn ($query) => $query
                ->whereDate('period', $period->toDateString())
                ->whereHas('document', fn ($query) => $query->where('status', 'posted'))
                ->with(['document', 'reversal.document'])->orderBy('revision')]);
    }

    private function map(Collection $records, CarbonImmutable $period): Collection
    {
        return $records->map(function (PropertyRecord $record) use ($period): array {
            $formula = null;
            if ($record->available_for_use_date && $record->useful_life_months && $record->residual_value !== null
                && in_array($record->status, ['available', 'issued', 'missing', 'damaged'], true)) {
                $formula = $this->calculator->amount((string) $record->acquisition_cost, (string) $record->residual_value,
                    (int) $record->useful_life_months, CarbonImmutable::parse($record->available_for_use_date), $period);
            }
            $net = '0.00';
            foreach ($record->depreciationEntries as $entry) {
                $net = bcadd($net, (string) $entry->amount, 2);
                if ($entry->reversal && $entry->reversal->document->status === 'posted') {
                    $net = bcadd($net, (string) $entry->reversal->amount, 2);
                }
            }

            return ['record' => $record, 'formula' => $formula, 'net' => $net];
        });
    }
}
