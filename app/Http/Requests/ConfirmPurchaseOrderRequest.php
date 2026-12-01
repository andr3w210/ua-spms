<?php

namespace App\Http\Requests;

use App\Enums\ItemClassification;
use App\Models\ClassificationMapping;
use App\Models\PurchaseOrder;
use App\Services\ItemClassificationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ConfirmPurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', PurchaseOrder::class);
    }

    public function rules(): array
    {
        $active = fn (string $table) => Rule::exists($table, 'id')->whereNull('deleted_at');

        return [
            'token' => ['required', 'string'],
            'po_number' => ['required', 'string', 'max:255', Rule::unique('purchase_orders', 'po_number'), Rule::unique('documents', 'document_number')],
            'po_date' => ['required', 'date_format:Y-m-d'],
            'mode_of_procurement' => ['required', 'string', 'max:255'],
            'delivery_date' => ['nullable', 'date_format:Y-m-d'],
            'delivery_place' => ['nullable', 'string', 'max:255'],
            'fund_id' => ['required', 'integer', $active('funds')],
            'office_id' => ['required', 'integer', $active('offices')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'signatory_id' => ['required', 'integer', $active('employees')],
            'supplier_id' => ['nullable', 'required_without:new_supplier', 'prohibits:new_supplier', 'integer', $active('suppliers')],
            'new_supplier' => ['nullable', 'required_without:supplier_id', 'prohibits:supplier_id', 'string', 'max:255', Rule::unique('suppliers', 'name')],
            'items' => ['required', 'array', 'min:1', 'max:250'],
            'items.*.source_stock_number' => ['nullable', 'string', 'max:255'],
            'items.*.description' => ['required', 'string', 'max:2000'],
            'items.*.unit_id' => ['nullable', 'required_without:items.*.new_unit_name', 'prohibits:items.*.new_unit_name', 'integer', $active('units')],
            'items.*.new_unit_name' => ['nullable', 'required_without:items.*.unit_id', 'prohibits:items.*.unit_id', 'string', 'max:255', Rule::unique('units', 'name')],
            'items.*.new_unit_abbreviation' => ['nullable', 'required_with:items.*.new_unit_name', 'string', 'max:255', Rule::unique('units', 'abbreviation')],
            'items.*.category_id' => ['required', 'integer', $active('categories')],
            'items.*.chart_of_account_id' => ['required', 'integer', $active('chart_of_accounts')],
            'items.*.quantity' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/', 'numeric', 'min:0'],
            'items.*.total' => ['required', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/', 'numeric', 'min:0'],
            'items.*.classification' => ['required', Rule::in(['auto', ...array_column(ItemClassification::cases(), 'value')])],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $draft = $this->session()->get('po_preview');
            if (! is_array($draft) || ! is_string($draft['token'] ?? null)
                || ! is_string($this->input('token')) || ! hash_equals($draft['token'], $this->input('token'))) {
                $validator->errors()->add('token', 'The PO preview has expired. Start again.');
            }
            if (! is_array($this->input('items'))) {
                return;
            }
            foreach ($this->input('items') as $index => $item) {
                if (! is_array($item) || $validator->errors()->has("items.$index.quantity")
                    || $validator->errors()->has("items.$index.unit_cost")
                    || $validator->errors()->has("items.$index.total")) {
                    continue;
                }
                $expected = bcadd(bcmul((string) $item['quantity'], (string) $item['unit_cost'], 5), '0.005', 2);
                if (bccomp($expected, (string) $item['total'], 2) !== 0) {
                    $validator->errors()->add("items.$index.total", 'Amount must equal quantity multiplied by unit cost, rounded to centavos.');
                }
                $classification = $item['classification'] ?? null;
                if ($classification === 'auto' && ! $validator->errors()->has("items.$index.category_id") && ! $validator->errors()->has("items.$index.chart_of_account_id")) {
                    $mapping = ClassificationMapping::where('category_id', $item['category_id'])
                        ->where('chart_of_account_id', $item['chart_of_account_id'])->first();
                    if (! $mapping) {
                        $validator->errors()->add("items.$index.classification", 'No mapping exists; select a classification override.');

                        continue;
                    }
                    $classification = app(ItemClassificationService::class)->classify($mapping->classification, (string) $item['unit_cost'])->value;
                }
                if (in_array($classification, [ItemClassification::SemiExpendableLow->value, ItemClassification::SemiExpendableHigh->value, ItemClassification::Ppe->value], true)
                    && bccomp((string) $item['quantity'], bcadd((string) $item['quantity'], '0', 0), 3) !== 0) {
                    $validator->errors()->add("items.$index.quantity", 'Property quantities must be whole numbers.');
                }
            }
        }];
    }
}
