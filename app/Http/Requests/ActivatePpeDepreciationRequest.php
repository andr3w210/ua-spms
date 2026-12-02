<?php

namespace App\Http\Requests;

use App\Models\PropertyRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ActivatePpeDepreciationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manageDepreciation', PropertyRecord::class);
    }

    public function rules(): array
    {
        return ['available_for_use_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']];
    }
}
