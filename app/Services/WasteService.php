<?php

namespace App\Services;

use App\Models\Disposal;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Activitylog\Support\CauserResolver;

class WasteService
{
    public function __construct(private DocumentNumberService $numbers, private StockService $stock, private DocumentReversalService $reversals) {}

    public function create(array $data, User $user): Document
    {
        Gate::forUser($user)->authorize('create', Disposal::class);
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'fund_id' => ['required', 'integer', Rule::exists('funds', 'id')->whereNull('deleted_at')],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:250'],
            'items.*.item_id' => ['required', 'integer', 'distinct', Rule::exists('items', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/', 'numeric', 'gt:0'],
            'items.*.reason' => ['required', 'string', 'max:2000'],
        ])->validate();
        $employee = $this->employee($user);

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($data, $user, $employee): Document {
            $fund = Fund::whereKey($data['fund_id'])->lockForUpdate()->firstOrFail();
            $ids = array_column($data['items'], 'item_id');
            $this->stock->lockStock($fund->id, $ids);
            $items = Item::whereKey($ids)->with('category')->get();
            if ($items->count() !== count($ids) || $items->contains(fn ($item) => ! $item->category || $item->category->trashed() || $item->category->type !== 'supplies')) {
                throw ValidationException::withMessages(['items' => 'WMR stock must be active supply items still in inventory.']);
            }
            $entity = Setting::where('key', 'entity_name')->value('value');
            if (! is_string($entity) || $entity === '') {
                throw new RuntimeException('Entity name is not configured.');
            }
            $date = CarbonImmutable::parse($data['document_date']);
            $document = Document::create([
                'type' => 'WMR', 'document_number' => $this->numbers->next('WMR', $date), 'document_date' => $date,
                'fund_id' => $fund->id, 'office_id' => $data['office_id'], 'entity_name' => $entity,
                'fund_cluster' => $fund->fund_cluster, 'responsibility_center_code' => $data['responsibility_center_code'],
                'status' => 'draft', 'created_by' => $user->id,
            ]);
            $document->signatories()->create(['employee_id' => $employee->id, 'role' => 'prepared_by', 'name' => $employee->name, 'position' => $employee->position]);
            foreach ($data['items'] as $line) {
                $document->wasteItems()->create($line);
            }

            return $document;
        }, 3));
    }

    public function submit(Document $original, User $user): void
    {
        Gate::forUser($user)->authorize('create', Disposal::class);
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($original): void {
            $document = Document::whereKey($original->id)->lockForUpdate()->firstOrFail();
            if ($document->type !== 'WMR' || $document->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Only a draft WMR may be submitted.']);
            }
            $document->update(['status' => 'submitted']);
        }, 3));
    }

    public function approve(Document $original, User $user): void
    {
        Gate::forUser($user)->authorize('approve', Disposal::class);
        $employee = $this->employee($user);
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($original, $user, $employee): void {
            $document = Document::whereKey($original->id)->lockForUpdate()->firstOrFail();
            if ($document->type !== 'WMR' || $document->status !== 'submitted' || (int) $document->created_by === (int) $user->id) {
                throw ValidationException::withMessages(['status' => 'A submitted WMR and a different approver are required.']);
            }
            $lines = $document->wasteItems()->orderBy('item_id')->lockForUpdate()->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'A WMR requires supply items.']);
            }
            $this->stock->lockStock($document->fund_id, $lines->pluck('item_id')->all());
            foreach ($lines as $line) {
                $this->stock->issue($document, $line->item_id, (string) $line->quantity);
            }
            $document->signatories()->create(['employee_id' => $employee->id, 'role' => 'approved_by', 'name' => $employee->name, 'position' => $employee->position]);
            $document->update(['status' => 'posted', 'posted_at' => now()]);
        }, 3));
    }

    public function reverse(Document $original, array $data, User $user): Document
    {
        Gate::forUser($user)->authorize('reverse', Disposal::class);
        if ($original->type !== 'WMR') {
            throw ValidationException::withMessages(['document' => 'Only WMR documents are accepted.']);
        }
        $employee = $this->employee($user);
        $data['signatory_id'] = $employee->id;

        return $this->reversals->reverse($original, $data, $user);
    }

    private function employee(User $user): Employee
    {
        return $user->employee ?? throw ValidationException::withMessages(['signatory' => 'The user must be linked to an active employee.']);
    }
}
