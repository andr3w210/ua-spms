<?php

namespace App\Http\Requests;

use App\Models\Setting;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SettingsUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage', Setting::class);
    }

    public function rules(): array
    {
        $format = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && (substr_count($value, 'YEAR') !== 1 || substr_count($value, 'SERIAL') !== 1)) {
                $fail('The format must contain YEAR and SERIAL exactly once.');
            }
        };

        return [
            'entity_name' => ['required', 'string', 'max:255'],
            'semi_expendable_low_value_max' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'ppe_min' => ['required', 'numeric', 'decimal:0,2', 'gt:semi_expendable_low_value_max', 'max:999999999999.99'],
            'depreciation_residual_percent' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'semi_property_number_format' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/', $format, 'different:ppe_property_number_format'],
            'ppe_property_number_format' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/', $format],
        ];
    }
}
