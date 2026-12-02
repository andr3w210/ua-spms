<?php

namespace App\Services;

use App\Models\Category;
use App\Models\DepreciationEntry;
use App\Models\DepreciationReversal;
use App\Models\Document;
use App\Models\Fund;
use App\Models\PropertyRecord;
use App\Models\Setting;
use App\Models\User;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Activitylog\Support\CauserResolver;

class DepreciationService
{
    public function __construct(private StraightLineDepreciation $calculator, private DocumentNumberService $numbers) {}

    public function activate(PropertyRecord $property, string $availableDate, User $user): void
    {
        Gate::forUser($user)->authorize('manageDepreciation', PropertyRecord::class);
        Validator::make(['available_for_use_date' => $availableDate], [
            'available_for_use_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ])->validate();
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($property, $availableDate, $user): void {
            $record = PropertyRecord::whereKey($property->id)->lockForUpdate()->firstOrFail();
            if ($record->classification !== 'ppe' || ! in_array($record->status, ['available', 'issued', 'missing', 'damaged'], true)
                || $record->available_for_use_date !== null || $availableDate < $record->acquisition_date->format('Y-m-d')
                || $record->depreciationEntries()->exists()) {
                throw ValidationException::withMessages(['available_for_use_date' => 'An unactivated PPE asset with no depreciation history and a date on or after acquisition is required.']);
            }
            $category = Category::whereKey($record->item->category_id)->lockForUpdate()->first();
            if (! $category || ! $category->useful_life_months || $category->useful_life_months < 1) {
                throw ValidationException::withMessages(['available_for_use_date' => 'Configure a positive useful life for the active category first.']);
            }
            $percent = Setting::where('key', 'depreciation_residual_percent')->lockForUpdate()->value('value');
            if (! is_string($percent) || ! preg_match('/^\d+(?:\.\d{1,2})?$/', $percent)
                || bccomp($percent, '100', 2) > 0) {
                throw new RuntimeException('The depreciation residual percentage is missing or invalid.');
            }
            $residual = bcadd(bcdiv(bcmul((string) $record->acquisition_cost, $percent, 4), '100', 3), '0.005', 2);
            $record->update([
                'available_for_use_date' => $availableDate,
                'depreciation_activated_by_user_id' => $user->id,
                'useful_life_months' => $category->useful_life_months,
                'residual_value' => $residual,
            ]);
        }));
    }

    /**
     * @return array{posted: int, not_activated: int, blocked: array<int, string>}
     */
    public function postThrough(CarbonImmutable $through, User $user, bool $repostReversed = false): array
    {
        Gate::forUser($user)->authorize('manageDepreciation', PropertyRecord::class);
        $actor = $user->employee;
        if (! $actor) {
            throw new RuntimeException('The depreciation actor must be linked to an active employee.');
        }
        $through = CarbonImmutable::createFromFormat('!Y-m-d', $through->format('Y-m-01'));
        if ($through->format('Y-m') >= CarbonImmutable::now('Asia/Manila')->format('Y-m')) {
            throw ValidationException::withMessages(['period' => 'Only completed depreciation periods can be posted.']);
        }

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($through, $user, $actor, $repostReversed): array {
            $records = PropertyRecord::where('classification', 'ppe')->orderBy('id')->lockForUpdate()->get();
            $result = ['posted' => 0, 'not_activated' => 0, 'blocked' => []];
            foreach ($records as $record) {
                if (in_array($record->status, ['disposed', 'lost', 'reversed'], true)) {
                    continue;
                }
                if ($record->available_for_use_date === null) {
                    $result['not_activated']++;

                    continue;
                }
                if (! in_array($record->status, ['available', 'issued', 'missing', 'damaged'], true)
                    || ! $record->useful_life_months || $record->residual_value === null) {
                    throw new RuntimeException("PPE {$record->property_number} has invalid status or depreciation estimates.");
                }
                Fund::whereKey($record->fund_id)->lockForUpdate()->firstOrFail();
                $available = CarbonImmutable::parse($record->available_for_use_date);
                $first = $available->startOfMonth();
                if ($available->day > 15) {
                    $first = $first->addMonth();
                }
                $last = $first->addMonths((int) $record->useful_life_months - 1);
                $end = $through->lessThan($last) ? $through : $last;
                $history = $record->depreciationEntries()->with(['document', 'reversal.document'])
                    ->orderBy('period')->orderBy('revision')->lockForUpdate()->get();
                $periods = $history->groupBy(fn ($entry) => $entry->period->format('Y-m-d'));
                $accumulated = '0.00';
                foreach ($periods as $date => $entries) {
                    $expected = $this->calculator->amount(
                        (string) $record->acquisition_cost, (string) $record->residual_value,
                        (int) $record->useful_life_months, $available, CarbonImmutable::parse($date),
                    );
                    foreach ($entries->values() as $index => $entry) {
                        $reversal = $entry->reversal;
                        if ($entry->period->day !== 1 || (int) $entry->revision !== $index + 1
                            || $entry->document->type !== 'DEP' || $entry->document->status !== 'posted'
                            || bccomp((string) $entry->amount, $expected, 2) !== 0 || bccomp($expected, '0', 2) <= 0
                            || ($reversal && ($reversal->document->type !== 'REV' || $reversal->document->status !== 'posted'
                                || (int) $reversal->document->reverses_document_id !== (int) $entry->document_id
                                || bccomp((string) $reversal->amount, bcsub('0', (string) $entry->amount, 2), 2) !== 0))
                            || (! $reversal && $index !== $entries->count() - 1)) {
                            throw new RuntimeException("PPE {$record->property_number} has inconsistent depreciation history requiring review.");
                        }
                        if (! $reversal) {
                            $accumulated = bcadd($accumulated, (string) $entry->amount, 2);
                        }
                    }
                }
                if (bccomp($accumulated, bcsub((string) $record->acquisition_cost, (string) $record->residual_value, 2), 2) > 0) {
                    throw new RuntimeException("PPE {$record->property_number} exceeds its depreciable amount.");
                }
                for ($period = $first; $period->lessThanOrEqualTo($end); $period = $period->addMonth()) {
                    $entries = $periods->get($period->toDateString(), collect());
                    $active = $entries->filter(fn ($entry) => $entry->reversal === null);
                    if ($active->isNotEmpty()) {
                        continue;
                    }
                    if ($entries->isNotEmpty() && ! $repostReversed) {
                        $result['blocked'][] = $record->property_number.' '.$period->format('Y-m');
                        break;
                    }
                    $amount = $this->calculator->amount(
                        (string) $record->acquisition_cost, (string) $record->residual_value,
                        (int) $record->useful_life_months, $available, $period,
                    );
                    if (bccomp($amount, '0', 2) === 0) {
                        continue;
                    }
                    if ($history->contains(fn ($entry) => $entry->period->greaterThan($period) && $entry->reversal === null)) {
                        throw new RuntimeException("PPE {$record->property_number} has later depreciation; reverse later periods before correcting a gap.");
                    }
                    $accumulated = bcadd($accumulated, $amount, 2);
                    if (bccomp($accumulated, bcsub((string) $record->acquisition_cost, (string) $record->residual_value, 2), 2) > 0) {
                        throw new RuntimeException("PPE {$record->property_number} would exceed its depreciable amount.");
                    }
                    $assignment = $record->assignments()->whereDate('assigned_at', '<=', $period->endOfMonth()->toDateString())
                        ->orderByDesc('assigned_at')->orderByDesc('id')->lockForUpdate()->first();
                    if (! $assignment || $assignment->document->status !== 'posted'
                        || (int) $assignment->document->fund_id !== (int) $record->fund_id
                        || ! $assignment->document->responsibility_center_code) {
                        throw new RuntimeException("PPE {$record->property_number} has no verified custody document for {$period->format('Y-m')}.");
                    }
                    $source = $assignment->document;
                    $date = $period->endOfMonth();
                    $document = Document::create([
                        'type' => 'DEP', 'document_number' => $this->numbers->next('DEP', $date),
                        'document_date' => $date, 'fund_id' => $record->fund_id, 'office_id' => $assignment->office_id,
                        'entity_name' => $source->entity_name, 'fund_cluster' => $source->fund_cluster,
                        'responsibility_center_code' => $source->responsibility_center_code,
                        'status' => 'draft', 'created_by' => $user->id,
                    ]);
                    $document->signatories()->create([
                        'employee_id' => $actor->id, 'role' => 'prepared_by',
                        'name' => $actor->name, 'position' => $actor->position,
                    ]);
                    DepreciationEntry::create([
                        'property_record_id' => $record->id, 'document_id' => $document->id,
                        'period' => $period, 'amount' => $amount, 'revision' => $entries->count() + 1,
                    ]);
                    $document->update(['status' => 'posted', 'posted_at' => now()]);
                    $result['posted']++;
                }
            }

            return $result;
        }, 3));
    }

    public function reverse(DepreciationEntry $original, string $date, string $reason, User $user): Document
    {
        Gate::forUser($user)->authorize('manageDepreciation', PropertyRecord::class);
        $data = Validator::make(['document_date' => $date, 'reason' => $reason], [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:2000'],
        ])->validate();
        $actor = $user->employee;
        if (! $actor) {
            throw new RuntimeException('The depreciation actor must be linked to an active employee.');
        }

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($original, $data, $user, $actor): Document {
            $record = PropertyRecord::whereKey($original->property_record_id)->lockForUpdate()->firstOrFail();
            Fund::whereKey($record->fund_id)->lockForUpdate()->firstOrFail();
            $entry = DepreciationEntry::whereKey($original->id)->lockForUpdate()->firstOrFail();
            $document = Document::whereKey($entry->document_id)->lockForUpdate()->firstOrFail();
            $anotherEligible = User::role(Roles::manageDepreciationRoles())->whereHas('employee')
                ->whereKeyNot($user->id)->exists();
            if ($anotherEligible && $record->depreciation_activated_by_user_id === null) {
                throw ValidationException::withMessages(['entry' => 'The activation user is unknown; reconcile its audit history before reversal.']);
            }
            if ($anotherEligible && ((int) $document->created_by === (int) $user->id
                || (int) $record->depreciation_activated_by_user_id === (int) $user->id)) {
                throw ValidationException::withMessages(['entry' => 'A different eligible user must reverse an entry posted or activated by you.']);
            }
            if ($document->type !== 'DEP' || $document->status !== 'posted' || $entry->reversal()->exists()
                || $document->reversals()->exists() || $data['document_date'] < $document->document_date->format('Y-m-d')
                || in_array($record->status, ['disposed', 'lost', 'reversed'], true)
                || $record->depreciationEntries()->whereDate('period', $entry->period->toDateString())->where('revision', '>', $entry->revision)->exists()) {
                throw ValidationException::withMessages(['entry' => 'Only an unreversed posted entry without a later disposal or loss can be reversed on or after its document date.']);
            }
            if ($record->depreciationEntries()->whereDate('period', '>', $entry->period->toDateString())
                ->whereDoesntHave('reversal')->exists()) {
                throw ValidationException::withMessages(['entry' => 'Reverse later depreciation periods first.']);
            }
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['document_date']);
            $reversal = Document::create([
                'type' => 'REV', 'document_number' => $this->numbers->next('REV', $date),
                'document_date' => $date, 'fund_id' => $document->fund_id, 'office_id' => $document->office_id,
                'entity_name' => $document->entity_name, 'fund_cluster' => $document->fund_cluster,
                'responsibility_center_code' => $document->responsibility_center_code,
                'reverses_document_id' => $document->id, 'reversal_reason' => $data['reason'],
                'status' => 'draft', 'created_by' => $user->id,
            ]);
            $reversal->signatories()->create([
                'employee_id' => $actor->id, 'role' => 'authorized_by', 'name' => $actor->name, 'position' => $actor->position,
            ]);
            DepreciationReversal::create([
                'depreciation_entry_id' => $entry->id, 'document_id' => $reversal->id,
                'amount' => bcsub('0', (string) $entry->amount, 2),
            ]);
            $reversal->update(['status' => 'posted', 'posted_at' => now()]);

            return $reversal;
        }, 3));
    }
}
