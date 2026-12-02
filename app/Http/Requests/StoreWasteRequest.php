<?php

namespace App\Http\Requests;

use App\Models\Disposal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreWasteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Disposal::class);
    }

    public function rules(): array
    {
        return [
            'document_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'fund_id' => ['required', 'integer'],
            'office_id' => ['required', 'integer'],
            'responsibility_center_code' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:250'],
            'items.*.item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.reason' => ['required', 'string', 'max:2000'],
        ];
    }
}
