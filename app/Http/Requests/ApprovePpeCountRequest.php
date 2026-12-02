<?php

namespace App\Http\Requests;

use App\Models\PhysicalCount;
use App\Models\PropertyRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ApprovePpeCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $count = $this->route('physicalCount');

        return $count instanceof PhysicalCount && $count->document->type === 'RPCPPE'
            && Gate::allows('approveCount', [PropertyRecord::class, $count]);
    }

    public function rules(): array
    {
        return ['adjustment_date' => ['required', 'date_format:Y-m-d']];
    }
}
