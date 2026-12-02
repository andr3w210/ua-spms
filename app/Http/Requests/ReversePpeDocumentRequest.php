<?php

namespace App\Http\Requests;

use App\Models\PropertyRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReversePpeDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', PropertyRecord::class);
    }

    public function rules(): array
    {
        return [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:2000'],
            'signatory_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
        ];
    }
}
