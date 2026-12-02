<?php

namespace App\Services;

use App\Enums\ItemClassification;
use App\Enums\PurchaseOrderStatus;
use App\Models\ClassificationMapping;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Fund;
use App\Models\PoImport;
use App\Models\PurchaseOrder;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Activitylog\Support\CauserResolver;

class PurchaseOrderService
{
    public function __construct(private ItemClassificationService $classification) {}

    public function confirm(array $data, array $draft, User $user): PurchaseOrder
    {
        $disk = Storage::disk('local');
        $storedPath = null;
        $committed = false;
        try {
            if ($draft['source'] === 'upload') {
                $path = $disk->path($draft['path']);
                if (! is_file($path) || ! hash_equals($draft['sha256'], (string) hash_file('sha256', $path))) {
                    throw ValidationException::withMessages(['file' => 'The uploaded file is missing or changed; start a new preview.']);
                }
                $storedPath = 'purchase-orders/'.Str::uuid().'.'.pathinfo($draft['name'], PATHINFO_EXTENSION);
                if (! $disk->copy($draft['path'], $storedPath)) {
                    throw new RuntimeException('Unable to store the original PO file.');
                }
            }

            $po = app(CauserResolver::class)->withCauser($user, fn () => DB::transaction(function () use ($data, $draft, $user, $storedPath): PurchaseOrder {
                Setting::whereIn('key', ['semi_expendable_low_value_max', 'ppe_min'])->orderBy('key')->lockForUpdate()->get();
                $supplier = isset($data['supplier_id'])
                    ? Supplier::findOrFail($data['supplier_id'])
                    : Supplier::create(['name' => $data['new_supplier']]);
                $fund = Fund::findOrFail($data['fund_id']);
                $employee = Employee::findOrFail($data['signatory_id']);
                $entityName = Setting::where('key', 'entity_name')->value('value');
                if (! is_string($entityName) || $entityName === '') {
                    throw new RuntimeException('Entity name is not configured.');
                }

                $document = Document::create([
                    'type' => 'PO', 'document_number' => $data['po_number'], 'document_date' => $data['po_date'],
                    'fund_id' => $fund->id, 'office_id' => $data['office_id'], 'entity_name' => $entityName,
                    'fund_cluster' => $fund->fund_cluster, 'responsibility_center_code' => $data['responsibility_center_code'],
                    'status' => 'draft', 'created_by' => $user->id,
                ]);
                $document->signatories()->create([
                    'employee_id' => $employee->id, 'role' => 'authorized_official',
                    'name' => $employee->name, 'position' => $employee->position,
                ]);
                $po = PurchaseOrder::create([
                    'po_number' => $data['po_number'], 'po_date' => $data['po_date'], 'document_id' => $document->id,
                    'supplier_id' => $supplier->id, 'fund_id' => $fund->id, 'created_by' => $user->id,
                    'mode_of_procurement' => $data['mode_of_procurement'], 'delivery_date' => $data['delivery_date'] ?? null,
                    'delivery_place' => $data['delivery_place'] ?? null, 'status' => PurchaseOrderStatus::Imported,
                ]);

                foreach (array_values($data['items']) as $index => $line) {
                    if (isset($line['unit_id'])) {
                        $unit = Unit::findOrFail($line['unit_id']);
                    } else {
                        $unit = Unit::where('name', $line['new_unit_name'])->first();
                        if ($unit && $unit->abbreviation !== $line['new_unit_abbreviation']) {
                            throw ValidationException::withMessages(["items.$index.new_unit_name" => 'The unit name already exists with a different abbreviation.']);
                        }
                        if (! $unit && Unit::where('abbreviation', $line['new_unit_abbreviation'])->exists()) {
                            throw ValidationException::withMessages(["items.$index.new_unit_abbreviation" => 'This abbreviation already exists; choose the existing unit.']);
                        }
                        $unit ??= Unit::create(['name' => $line['new_unit_name'], 'abbreviation' => $line['new_unit_abbreviation']]);
                    }

                    $overridden = $line['classification'] !== 'auto';
                    $classification = $overridden
                        ? ItemClassification::from($line['classification'])
                        : $this->classification->classify(
                            ClassificationMapping::where('category_id', $line['category_id'])->where('chart_of_account_id', $line['chart_of_account_id'])->lockForUpdate()->firstOrFail()->classification,
                            (string) $line['unit_cost'],
                        );
                    if ($classification !== ItemClassification::Supply
                        && bccomp((string) $line['quantity'], bcadd((string) $line['quantity'], '0', 0), 3) !== 0) {
                        throw ValidationException::withMessages(["items.$index.quantity" => 'Property quantities must be whole numbers.']);
                    }
                    $po->items()->create([
                        'line_number' => $index + 1, 'source_stock_number' => $line['source_stock_number'] ?? null,
                        'unit_id' => $unit->id, 'category_id' => $line['category_id'], 'chart_of_account_id' => $line['chart_of_account_id'],
                        'description' => $line['description'], 'quantity' => $line['quantity'],
                        'unit_cost' => $line['unit_cost'], 'total' => $line['total'],
                        'classification' => $classification, 'classification_overridden' => $overridden,
                    ]);
                }

                if ($storedPath !== null) {
                    PoImport::create([
                        'purchase_order_id' => $po->id, 'imported_by' => $user->id,
                        'original_name' => $draft['name'], 'stored_path' => $storedPath, 'sha256' => $draft['sha256'],
                    ]);
                }

                return $po;
            }));
            $committed = true;

            return $po;
        } finally {
            if (! $committed && $storedPath !== null && $disk->exists($storedPath) && ! $disk->delete($storedPath)) {
                Log::error('Failed to remove a PO file after its database transaction failed.', ['path' => $storedPath]);
            }
        }
    }
}
