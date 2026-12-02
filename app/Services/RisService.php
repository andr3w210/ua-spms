<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\Ris;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

class RisService
{
    public function __construct(private DocumentNumberService $numbers, private StockService $stock) {}

    public function create(array $data, User $user): Ris
    {
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'fund_id' => ['required', 'integer', Rule::exists('funds', 'id')->whereNull('deleted_at')],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'purpose' => ['required', 'string', 'max:2000'],
            'requested_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'approved_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'issued_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'received_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'items' => ['required', 'array', 'min:1', 'max:250'],
            'items.*.item_id' => ['required', 'integer', 'distinct', Rule::exists('items', 'id')->whereNull('deleted_at')],
            'items.*.quantity_requested' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/', 'numeric', 'gt:0'],
        ])->validate();

        Gate::forUser($user)->authorize('createForOffice', [Ris::class, (int) $data['office_id']]);

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($data, $user): Ris {
            $fund = Fund::findOrFail($data['fund_id']);
            $entityName = Setting::where('key', 'entity_name')->value('value');
            if (! is_string($entityName) || $entityName === '') {
                throw new \RuntimeException('Entity name is not configured.');
            }
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['document_date']);
            $document = Document::create([
                'type' => 'RIS', 'document_number' => $this->numbers->next('RIS', $date),
                'document_date' => $date, 'fund_id' => $fund->id, 'office_id' => $data['office_id'],
                'entity_name' => $entityName, 'fund_cluster' => $fund->fund_cluster,
                'responsibility_center_code' => $data['responsibility_center_code'],
                'status' => 'draft', 'created_by' => $user->id,
            ]);
            foreach (['requested_by', 'approved_by', 'issued_by', 'received_by'] as $role) {
                $employee = Employee::findOrFail($data[$role]);
                $document->signatories()->create([
                    'employee_id' => $employee->id, 'role' => $role,
                    'name' => $employee->name, 'position' => $employee->position,
                ]);
            }
            $ris = Ris::create(['document_id' => $document->id, 'purpose' => $data['purpose']]);
            foreach ($data['items'] as $item) {
                $ris->items()->create(['item_id' => $item['item_id'], 'quantity_requested' => $item['quantity_requested']]);
            }

            return $ris;
        }));
    }

    public function advance(Ris $ris, string $next, User $user): void
    {
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($ris, $next, $user): void {
            $document = Document::whereKey($ris->document_id)->lockForUpdate()->firstOrFail();
            $ris = Ris::whereKey($ris->id)->lockForUpdate()->firstOrFail();
            $ris->setRelation('document', $document);
            $allowed = ['draft' => 'submitted', 'submitted' => 'approved'];
            if (($allowed[$document->status] ?? null) !== $next) {
                throw ValidationException::withMessages(['status' => 'Invalid RIS status transition.']);
            }
            Gate::forUser($user)->authorize($next === 'submitted' ? 'submit' : 'approve', $ris);
            if ($next === 'approved') {
                $this->requireSignatory($document, $user, 'approved_by');
                $ris->update(['approved_by_user_id' => $user->id]);
            }
            $document->update(['status' => $next]);
        }));
    }

    public function issue(Ris $ris, array $quantities, User $user): void
    {
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($ris, $quantities, $user): void {
            $document = Document::whereKey($ris->document_id)->lockForUpdate()->firstOrFail();
            $ris = Ris::whereKey($ris->id)->lockForUpdate()->firstOrFail();
            $ris->setRelation('document', $document);
            if ($document->status !== 'approved') {
                throw ValidationException::withMessages(['status' => 'The RIS must be approved before issuance.']);
            }
            Gate::forUser($user)->authorize('issue', $ris);
            $this->requireSignatory($document, $user, 'issued_by');
            $lines = $ris->items()->orderBy('id')->lockForUpdate()->get();
            if ($lines->isEmpty() || count($quantities) !== $lines->count()) {
                throw ValidationException::withMessages(['items' => 'Enter an issued quantity for every RIS line.']);
            }
            $this->stock->lockStock($document->fund_id, $lines->pluck('item_id')->all());
            $anyIssued = false;
            foreach ($lines as $line) {
                $quantity = $quantities[$line->id] ?? null;
                if (! is_string($quantity) && ! is_int($quantity)) {
                    throw ValidationException::withMessages(['items' => 'Enter a valid issued quantity for every line.']);
                }
                $quantity = (string) $quantity;
                if (! preg_match('/^\d{1,9}(?:\.\d{1,3})?$/', $quantity)
                    || bccomp($quantity, (string) $line->quantity_requested, 3) > 0) {
                    throw ValidationException::withMessages(['items' => 'Issued quantity must be nonnegative and cannot exceed the requested quantity.']);
                }
                if (bccomp($quantity, '0', 3) > 0) {
                    $this->stock->issue($document, $line->item_id, $quantity, $line->id);
                    $anyIssued = true;
                }
                $line->update(['quantity_issued' => $quantity]);
            }
            if (! $anyIssued) {
                throw ValidationException::withMessages(['items' => 'At least one quantity must be issued.']);
            }
            $document->update(['status' => 'posted', 'posted_at' => now()]);
        }));
    }

    private function requireSignatory(Document $document, User $user, string $role): void
    {
        $employee = $user->employee()->first();
        $signatory = $document->signatories()->where('role', $role)->first();
        if (! $employee || ! $signatory || (int) $employee->id !== (int) $signatory->employee_id) {
            throw ValidationException::withMessages(['signatory' => 'The acting user must be linked to the employee selected for this action.']);
        }
    }
}
