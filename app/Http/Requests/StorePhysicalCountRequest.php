<?php

namespace App\Http\Requests;

use App\Models\PhysicalCount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StorePhysicalCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', PhysicalCount::class);
    }

    public function rules(): array
    {
        return [
            'count_date' => ['required', 'date_format:Y-m-d'],
            'fund_id' => ['required', 'integer', Rule::exists('funds', 'id')->whereNull('deleted_at')],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'counted_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'approved_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:250'],
            'items.*.item_id' => ['required', 'integer', 'distinct', Rule::exists('items', 'id')->whereNull('deleted_at')],
            'items.*.counted_quantity' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/'],
            'items.*.adjustment_unit_cost' => ['nullable', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'items.*.valuation_basis' => ['nullable', 'string', 'max:2000'],
            'items.*.remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
