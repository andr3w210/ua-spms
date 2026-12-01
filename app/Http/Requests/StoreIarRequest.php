<?php

namespace App\Http\Requests;

use App\Models\Iar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreIarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Iar::class);
    }

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (is_array($items)) {
            $this->merge(['items' => array_filter($items, fn ($item) => ! is_array($item) || ($item['quantity'] ?? '') !== '')]);
        }
    }

    public function rules(): array
    {
        return [
            'purchase_order_id' => ['required', 'integer', Rule::exists('purchase_orders', 'id')->whereNull('deleted_at')],
            'document_date' => ['required', 'date_format:Y-m-d'],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'inspector_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'receiver_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'invoice_number' => ['nullable', 'string', 'max:255'],
            'invoice_date' => ['nullable', 'date_format:Y-m-d'],
            'items' => ['required', 'array', 'min:1', 'max:250'],
            'items.*.purchase_order_item_id' => ['required', 'integer', 'distinct'],
            'items.*.item_id' => ['nullable', 'integer'],
            'items.*.new_stock_number' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/', 'numeric', 'gt:0'],
        ];
    }
}
