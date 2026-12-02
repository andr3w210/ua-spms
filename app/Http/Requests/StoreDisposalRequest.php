<?php

namespace App\Http\Requests;

use App\Models\Disposal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreDisposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Disposal::class);
    }

    public function rules(): array
    {
        return [
            'document_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'mode' => ['required', Rule::in(['sale', 'transfer_without_cost', 'destruction', 'others'])],
            'mode_details' => ['required', 'string', 'max:2000'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:250'],
            'items.*.property_record_id' => ['required', 'integer', 'distinct'],
            'items.*.condition' => ['required', 'string', 'max:255'],
            'items.*.appraised_value' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'items.*.remarks' => ['nullable', 'string', 'max:2000'],
            'committee' => ['required', 'array', 'min:2', 'max:20'],
            'committee.*' => ['required', 'integer', 'distinct'],
            'findings' => ['required', 'string', 'max:5000'],
        ];
    }
}
