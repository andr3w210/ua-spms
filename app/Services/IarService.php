<?php

namespace App\Services;

use App\Enums\ItemClassification;
use App\Enums\PurchaseOrderStatus;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Iar;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

class IarService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private StockService $stock,
        private SemiExpendableReceiptService $semiReceipts,
        private PpeReceiptService $ppeReceipts,
    ) {}

    public function create(PurchaseOrder $purchaseOrder, array $data, User $user): Iar
    {
        $data = Validator::make($data, [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'inspector_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'receiver_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'invoice_number' => ['nullable', 'string', 'max:255'],
            'invoice_date' => ['nullable', 'date_format:Y-m-d'],
            'items' => ['required', 'array', 'min:1', 'max:250'],
            'items.*.purchase_order_item_id' => ['required', 'integer', 'distinct'],
            'items.*.item_id' => ['nullable', 'integer', Rule::exists('items', 'id')->whereNull('deleted_at')],
            'items.*.new_stock_number' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/', 'numeric', 'gt:0'],
        ])->validate();

        return app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($purchaseOrder, $data, $user): Iar {
            $po = PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();
            if ($po->status === PurchaseOrderStatus::Cancelled) {
                throw ValidationException::withMessages(['purchase_order' => 'A cancelled PO cannot be received.']);
            }
            $lines = $po->items()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['document_date']);
            $entityName = Setting::where('key', 'entity_name')->value('value');
            if (! is_string($entityName) || $entityName === '') {
                throw new \RuntimeException('Entity name is not configured.');
            }
            $fund = $po->fund()->firstOrFail();
            $document = Document::create([
                'type' => 'IAR', 'document_number' => $this->numbers->next('IAR', $date),
                'document_date' => $date, 'fund_id' => $fund->id, 'office_id' => $data['office_id'],
                'entity_name' => $entityName, 'fund_cluster' => $fund->fund_cluster,
                'responsibility_center_code' => $data['responsibility_center_code'], 'status' => 'draft',
                'created_by' => $user->id,
            ]);
            foreach (['inspector' => 'inspector_id', 'receiver' => 'receiver_id'] as $role => $key) {
                $employee = Employee::findOrFail($data[$key]);
                $document->signatories()->create([
                    'employee_id' => $employee->id, 'role' => $role,
                    'name' => $employee->name, 'position' => $employee->position,
                ]);
            }
            $iar = Iar::create([
                'document_id' => $document->id, 'purchase_order_id' => $po->id, 'supplier_id' => $po->supplier_id,
                'purchase_order_number' => $po->po_number, 'purchase_order_date' => $po->po_date,
                'invoice_number' => $data['invoice_number'] ?? null, 'invoice_date' => $data['invoice_date'] ?? null,
            ]);
            foreach ($data['items'] as $index => $input) {
                $line = $lines->get($input['purchase_order_item_id']);
                if (! $line || bccomp($input['quantity'], bcsub($line->quantity, $line->quantity_received, 3), 3) > 0) {
                    throw ValidationException::withMessages(["items.$index.quantity" => 'The PO line is missing or the quantity exceeds its pending balance.']);
                }
                if ($line->classification !== ItemClassification::Supply
                    && bccomp($input['quantity'], bcadd($input['quantity'], '0', 0), 3) !== 0) {
                    throw ValidationException::withMessages(["items.$index.quantity" => 'Property quantities must be whole numbers.']);
                }
                $itemId = $line->item_id ?? ($input['item_id'] ?? null);
                if ($line->item_id && isset($input['item_id']) && (int) $input['item_id'] !== (int) $line->item_id) {
                    throw ValidationException::withMessages(["items.$index.item_id" => 'This PO line is already linked to another item.']);
                }
                if ($itemId) {
                    $item = Item::findOrFail($itemId);
                    if ((int) $item->unit_id !== (int) $line->unit_id
                        || (int) $item->category_id !== (int) $line->category_id
                        || (int) $item->chart_of_account_id !== (int) $line->chart_of_account_id) {
                        throw ValidationException::withMessages(["items.$index.item_id" => 'The selected item must match the PO unit, category and UACS account.']);
                    }
                } else {
                    $stockNumber = $input['new_stock_number'] ?? '';
                    if ($stockNumber === '' || Item::withTrashed()->where('stock_number', $stockNumber)->exists()) {
                        throw ValidationException::withMessages(["items.$index.new_stock_number" => 'Enter a unique stock number or select an existing item.']);
                    }
                    $item = Item::create([
                        'stock_number' => $stockNumber, 'name' => mb_substr($line->description, 0, 255),
                        'description' => $line->description, 'unit_id' => $line->unit_id,
                        'category_id' => $line->category_id, 'chart_of_account_id' => $line->chart_of_account_id,
                    ]);
                }
                if (! $line->item_id) {
                    $line->update(['item_id' => $item->id]);
                }
                $iar->items()->create([
                    'purchase_order_item_id' => $line->id, 'item_id' => $item->id,
                    'quantity' => $input['quantity'], 'unit_cost' => $line->unit_cost,
                ]);
            }

            return $iar;
        }));
    }

    public function advance(Iar $iar, string $next, User $user): void
    {
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($iar, $next): void {
            $document = Document::whereKey($iar->document_id)->lockForUpdate()->firstOrFail();
            $allowed = ['draft' => 'for_inspection', 'for_inspection' => 'accepted'];
            if (($allowed[$document->status] ?? null) !== $next) {
                throw ValidationException::withMessages(['status' => 'Invalid IAR status transition.']);
            }
            $document->update(['status' => $next]);
        }));
    }

    public function post(Iar $iar, User $user): void
    {
        app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($iar): void {
            $document = Document::whereKey($iar->document_id)->lockForUpdate()->firstOrFail();
            if ($document->status !== 'accepted' || ! $iar->purchase_order_id) {
                throw ValidationException::withMessages(['status' => 'An accepted IAR linked to a PO is required.']);
            }
            $po = PurchaseOrder::whereKey($iar->purchase_order_id)->lockForUpdate()->firstOrFail();
            if ($po->status === PurchaseOrderStatus::Cancelled || (int) $po->fund_id !== (int) $document->fund_id) {
                throw ValidationException::withMessages(['purchase_order' => 'The PO is cancelled or its fund does not match the IAR.']);
            }
            $poLines = $po->items()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $iarLines = $iar->items()->orderBy('id')->lockForUpdate()->get();
            if ($iarLines->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'At least one IAR line is required.']);
            }
            $this->stock->lockStock($document->fund_id, $iarLines->pluck('item_id')->all());
            $receiver = null;
            foreach ($iarLines as $line) {
                $poLine = $poLines->get($line->purchase_order_item_id);
                if (! $poLine || (int) $poLine->item_id !== (int) $line->item_id
                    || bccomp((string) $line->quantity, '0', 3) <= 0
                    || bccomp((string) $line->unit_cost, $poLine->unit_cost, 2) !== 0
                    || bccomp((string) $line->quantity, bcsub($poLine->quantity, $poLine->quantity_received, 3), 3) > 0) {
                    throw ValidationException::withMessages(['items' => 'An IAR line is invalid or exceeds the remaining PO balance.']);
                }
                if ($poLine->classification !== ItemClassification::Supply
                    && bccomp((string) $line->quantity, bcadd((string) $line->quantity, '0', 0), 3) !== 0) {
                    throw ValidationException::withMessages(['items' => 'Property quantities must be whole numbers.']);
                }
                $before = $poLine->quantity_received;
                $after = bcadd($before, (string) $line->quantity, 3);
                $line->update(['received_before' => $before]);
                if ($poLine->classification === ItemClassification::Supply) {
                    $beforeValue = bcadd(bcmul($before, $poLine->unit_cost, 5), '0.005', 2);
                    $afterValue = bcadd(bcmul($after, $poLine->unit_cost, 5), '0.005', 2);
                    $this->stock->receive($document, $line->item_id, (string) $line->quantity, $poLine->unit_cost, $line->id, bcsub($afterValue, $beforeValue, 2));
                } elseif (in_array($poLine->classification, [ItemClassification::SemiExpendableLow, ItemClassification::SemiExpendableHigh, ItemClassification::Ppe], true)) {
                    if ($receiver === null) {
                        $signatory = $document->signatories()->where('role', 'receiver')->first();
                        $receiver = $signatory ? Employee::withTrashed()->find($signatory->employee_id) : null;
                        if ($receiver === null) {
                            throw ValidationException::withMessages(['receiver' => 'An active receiving custodian is required for property.']);
                        }
                    }
                    if ($poLine->classification === ItemClassification::Ppe) {
                        $this->ppeReceipts->createRecords($line, $document, $receiver);
                    } else {
                        $this->semiReceipts->createRecords($line, $document, $receiver);
                    }
                }
                $poLine->update(['quantity_received' => $after]);
            }
            $allReceived = $poLines->every(fn ($line) => bccomp($line->quantity_received, $line->quantity, 3) === 0);
            $po->update(['status' => $allReceived ? PurchaseOrderStatus::FullyDelivered : PurchaseOrderStatus::PartiallyDelivered]);
            $document->update(['status' => 'posted', 'posted_at' => now()]);
        }));
    }
}
