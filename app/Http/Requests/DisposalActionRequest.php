<?php

namespace App\Http\Requests;

use App\Models\Disposal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class DisposalActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $action = $this->route()->getActionMethod();
        $ability = match ($action) {
            'approveLoss', 'approveDisposal' => 'approve',
            'recordRelief', 'reverseRelief' => 'recordRelief',
            default => 'reverse',
        };

        return Gate::allows($ability, Disposal::class);
    }

    public function rules(): array
    {
        return match ($this->route()->getActionMethod()) {
            'approveLoss', 'approveDisposal' => ['approved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']],
            'recordRelief' => [
                'document_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
                'authority_reference' => ['required', 'string', 'max:255'],
                'remarks' => ['nullable', 'string', 'max:2000'],
            ],
            default => [
                'document_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
                'reason' => ['required', 'string', 'max:2000'],
            ],
        };
    }
}
