<?php

namespace App\Http\Requests;

use App\Support\MasterData;
use App\Support\Roles;
use App\Models\Employee;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MasterDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        $model = MasterData::get($this->route('type'))['model'];
        $id = $this->route('record');

        if ($id !== null) {
            abort_unless(ctype_digit((string) $id), 404);

            return Gate::allows('update', $model::findOrFail((int) $id));
        }

        return Gate::allows('create', $model);
    }

    public function rules(): array
    {
        $id = $this->route('record') === null ? null : (int) $this->route('record');
        $required = ['required', 'string', 'max:255'];
        $optional = ['nullable', 'string', 'max:255'];
        $active = fn (string $table) => Rule::exists($table, 'id')->whereNull('deleted_at');
        $campusId = $this->input('campus_id');
        $campusId = is_scalar($campusId) && ctype_digit((string) $campusId) ? (int) $campusId : null;
        $categoryId = $this->input('category_id');
        $categoryId = is_scalar($categoryId) && ctype_digit((string) $categoryId) ? (int) $categoryId : null;

        return match ($this->route('type')) {
            'campuses' => [
                'name' => [...$required, Rule::unique('campuses', 'name')->ignore($id)],
                'address' => $optional,
            ],
            'offices' => [
                'campus_id' => ['required', 'integer', $active('campuses')],
                'name' => [...$required, Rule::unique('offices', 'name')->where('campus_id', $campusId)->ignore($id)],
                'responsibility_center_code' => $optional,
            ],
            'employees' => [
                'office_id' => ['required', 'integer', $active('offices')],
                'user_id' => $this->user()->hasRole(Roles::ADMIN)
                    ? ['nullable', 'integer', Rule::exists('users', 'id'), Rule::unique('employees', 'user_id')->ignore($id),
                        function (string $attribute, mixed $value, Closure $fail) use ($id): void {
                            if (config('spms.accounting_enabled', false) || ! is_scalar($value) || ! ctype_digit((string) $value)) {
                                return;
                            }
                            $user = User::find((int) $value);
                            $existing = $id === null ? null : Employee::whereKey($id)->value('user_id');
                            if ($user && $user->hasRole(Roles::ACCOUNTING) && (int) $existing !== (int) $user->id) {
                                $fail('This account is unavailable while Accounting is disabled.');
                            }
                        }]
                    : ['prohibited'],
                'employee_number' => [...$required, Rule::unique('employees', 'employee_number')->ignore($id)],
                'name' => $required,
                'position' => $optional,
            ],
            'suppliers' => ['name' => $required, 'address' => $optional, 'contact_details' => $optional],
            'funds' => ['code' => [...$required, Rule::unique('funds', 'code')->ignore($id)], 'name' => $required, 'fund_cluster' => $required],
            'accounts' => ['code' => [...$required, Rule::unique('chart_of_accounts', 'code')->ignore($id)], 'name' => $required],
            'units' => [
                'name' => [...$required, Rule::unique('units', 'name')->ignore($id)],
                'abbreviation' => [...$required, Rule::unique('units', 'abbreviation')->ignore($id)],
            ],
            'categories' => [
                'name' => [...$required, Rule::unique('categories', 'name')->ignore($id)],
                'type' => ['required', Rule::in(['supplies', 'property'])],
                'useful_life_months' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
            ],
            'classification-mappings' => [
                'category_id' => ['required', 'integer', $active('categories')],
                'chart_of_account_id' => ['required', 'integer', $active('chart_of_accounts'), Rule::unique('classification_mappings', 'chart_of_account_id')->where('category_id', $categoryId)->ignore($id)],
                'classification' => ['required', Rule::in(['supply', 'property'])],
            ],
            default => abort(404),
        };
    }
}
