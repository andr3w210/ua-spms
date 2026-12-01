<?php

namespace App\Http\Requests;

use App\Models\Ris;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreRisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Ris::class);
    }

    public function rules(): array
    {
        return [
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
        ];
    }
}
