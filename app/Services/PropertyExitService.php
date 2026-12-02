<?php

namespace App\Services;

use App\Models\PropertyAssignment;
use App\Models\PropertyRecord;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class PropertyExitService
{
    public function __construct(private StraightLineDepreciation $calculator) {}

    public function validateCurrent(PropertyRecord $record, int $assignmentId, string $status, string $date): PropertyAssignment
    {
        $assignment = $record->assignments()->orderByDesc('id')->lockForUpdate()->first();
        if (! $assignment || (int) $assignment->id !== $assignmentId || $assignment->custody_state !== 'active'
            || $record->status !== $status || $assignment->assigned_at->format('Y-m-d') > $date
            || $record->propertyCountItems()->whereHas('physicalCount', fn ($query) => $query->where('count_date', '>', $date))->exists()) {
            throw ValidationException::withMessages(['property' => 'Property status or custody changed, or the effective date precedes custody or a physical count.']);
        }

        return $assignment;
    }

    public function carryingAmount(PropertyRecord $record, string $date): string
    {
        if ($record->classification !== 'ppe') {
            return (string) $record->acquisition_cost;
        }
        $entries = $record->depreciationEntries()->with(['document', 'reversal.document'])->orderBy('period')->orderBy('revision')->lockForUpdate()->get();
        $net = '0.00';
        foreach ($entries as $entry) {
            if ($entry->document->status !== 'posted' || $entry->document->document_date->format('Y-m-d') > $date
                || ($entry->reversal && ($entry->reversal->document->status !== 'posted'
                    || $entry->reversal->document->document_date->format('Y-m-d') > $date))) {
                throw ValidationException::withMessages(['property' => 'Depreciation history extends beyond the effective date or is incomplete.']);
            }
            $net = bcadd($net, (string) $entry->amount, 2);
            if ($entry->reversal) {
                $net = bcadd($net, (string) $entry->reversal->amount, 2);
            }
        }
        if ($record->available_for_use_date) {
            if (! $record->useful_life_months || $record->residual_value === null) {
                throw ValidationException::withMessages(['property' => 'Depreciation estimates require reconciliation.']);
            }
            $available = CarbonImmutable::parse($record->available_for_use_date);
            $first = $available->startOfMonth()->addMonths($available->day > 15 ? 1 : 0);
            $last = $first->addMonths((int) $record->useful_life_months - 1);
            $end = CarbonImmutable::parse($date)->startOfMonth()->subMonth();
            if ($end->greaterThan($last)) {
                $end = $last;
            }
            for ($period = $first; $period->lessThanOrEqualTo($end); $period = $period->addMonth()) {
                $amount = $this->calculator->amount((string) $record->acquisition_cost, (string) $record->residual_value,
                    (int) $record->useful_life_months, $available, $period);
                $active = $entries->filter(fn ($entry) => $entry->period->format('Y-m') === $period->format('Y-m') && ! $entry->reversal);
                if ((bccomp($amount, '0', 2) > 0 && ($active->count() !== 1 || bccomp((string) $active->first()->amount, $amount, 2) !== 0))
                    || (bccomp($amount, '0', 2) === 0 && $active->isNotEmpty())) {
                    throw ValidationException::withMessages(['property' => 'Post or reconcile all completed depreciation periods before this action.']);
                }
            }
        } elseif ($entries->isNotEmpty()) {
            throw ValidationException::withMessages(['property' => 'Legacy depreciation without an available-for-use date requires reconciliation.']);
        }
        $carrying = bcsub((string) $record->acquisition_cost, $net, 2);
        if (bccomp($net, '0', 2) < 0 || bccomp($carrying, '0', 2) < 0
            || ($record->residual_value !== null && bccomp($carrying, (string) $record->residual_value, 2) < 0)) {
            throw ValidationException::withMessages(['property' => 'Depreciation exceeds the permitted carrying amount.']);
        }

        return $carrying;
    }
}
