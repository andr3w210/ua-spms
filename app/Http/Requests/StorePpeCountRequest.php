<?php

namespace App\Http\Requests;

use App\Models\PropertyRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StorePpeCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', PropertyRecord::class);
    }

    public function rules(): array
    {
        return [
            'count_date' => ['required', 'date_format:Y-m-d'],
            'fund_id' => ['required', 'integer', Rule::exists('funds', 'id')->whereNull('deleted_at')],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'counted_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'items' => ['sometimes', 'array'],
            'items.*.property_record_id' => ['required', 'integer', 'distinct'],
            'items.*.assignment_id' => ['required', 'integer'],
            'items.*.found' => ['required', 'boolean'],
            'items.*.remarks' => ['nullable', 'string', 'max:2000'],
            'surpluses' => ['sometimes', 'array'],
            'surpluses.*.item_id' => ['required', 'integer', Rule::exists('items', 'id')->whereNull('deleted_at')],
            'surpluses.*.custodian_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'surpluses.*.acquisition_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:count_date'],
            'surpluses.*.valuation' => ['required', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/', 'numeric', 'gt:0'],
            'surpluses.*.valuation_basis' => ['required', 'string', 'max:2000'],
            'surpluses.*.evidence' => ['required', 'string', 'max:2000'],
        ];
    }
}
