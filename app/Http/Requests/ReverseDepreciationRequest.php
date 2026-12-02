<?php

namespace App\Http\Requests;

use App\Models\PropertyRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ReverseDepreciationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manageDepreciation', PropertyRecord::class);
    }

    public function rules(): array
    {
        return [
            'document_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }
}
