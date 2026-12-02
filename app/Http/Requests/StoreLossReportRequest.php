<?php

namespace App\Http\Requests;

use App\Models\Disposal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreLossReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Disposal::class);
    }

    public function rules(): array
    {
        return [
            'property_record_id' => ['required', 'integer'],
            'document_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'incident_type' => ['required', Rule::in(['lost', 'stolen', 'damaged', 'destroyed'])],
            'circumstances' => ['required', 'string', 'max:5000'],
            'evidence_reference' => ['required', 'string', 'max:255'],
        ];
    }
}
