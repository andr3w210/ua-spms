<?php

namespace App\Http\Requests;

use App\Models\PropertyRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StorePpeCustodyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', PropertyRecord::class);
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['PAR', 'RRPPE', 'PTR'])],
            'document_date' => ['required', 'date_format:Y-m-d'],
            'fund_id' => ['required', 'integer', Rule::exists('funds', 'id')->whereNull('deleted_at')],
            'office_id' => ['required', 'integer', Rule::exists('offices', 'id')->whereNull('deleted_at')],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'issued_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'received_by' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'records' => ['required', 'array', 'min:1', 'max:250'],
            'records.*' => ['required', 'integer', 'distinct', Rule::exists('property_records', 'id')->whereNull('deleted_at')],
        ];
    }
}
