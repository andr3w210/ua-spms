<?php

namespace App\Http\Requests;

use App\Models\PurchaseOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StartPurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', PurchaseOrder::class);
    }

    public function rules(): array
    {
        return [
            'source' => ['required', Rule::in(['manual', 'upload'])],
            'file' => ['required_if:source,upload', 'prohibited_if:source,manual', 'file', 'extensions:xls,xlsx,csv', 'max:2048'],
        ];
    }
}
