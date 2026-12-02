<?php

namespace App\Http\Controllers;

use App\Http\Requests\MasterDataRequest;
use App\Models\Office;
use App\Models\User;
use App\Support\MasterData;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MasterDataController extends Controller
{
    public function index(string $type): View
    {
        $definition = MasterData::get($type);
        $model = $definition['model'];
        Gate::authorize('viewAny', $model);

        return view('master-data.index', [
            'type' => $type,
            'definition' => $definition,
            'records' => $model::query()->orderBy($definition['order_by'] ?? 'name')->paginate(20),
            'options' => $this->options($definition),
        ]);
    }

    public function create(string $type): View
    {
        $definition = MasterData::get($type);
        Gate::authorize('create', $definition['model']);

        return view('master-data.form', [
            'type' => $type, 'definition' => $definition, 'record' => null,
            'options' => $this->options($definition),
        ]);
    }

    public function store(MasterDataRequest $request, string $type): RedirectResponse
    {
        $model = MasterData::get($type)['model'];
        DB::transaction(fn () => $model::create($request->validated()));

        return redirect()->route('master-data.index', ['type' => $type])->with('status', 'Record created.');
    }

    public function edit(string $type, string $record): View
    {
        $definition = MasterData::get($type);
        $model = $definition['model'];
        $record = $model::findOrFail($record);
        Gate::authorize('update', $record);

        return view('master-data.form', [
            'type' => $type, 'definition' => $definition, 'record' => $record,
            'options' => $this->options($definition),
        ]);
    }

    public function update(MasterDataRequest $request, string $type, string $record): RedirectResponse
    {
        $model = MasterData::get($type)['model'];
        DB::transaction(function () use ($model, $record, $request): void {
            $entity = $model::query()->lockForUpdate()->findOrFail($record);
            Gate::authorize('update', $entity);
            $entity->update($request->validated());
        });

        return redirect()->route('master-data.index', ['type' => $type])->with('status', 'Record updated.');
    }

    public function destroy(string $type, string $record): RedirectResponse
    {
        $model = MasterData::get($type)['model'];
        $archived = DB::transaction(function () use ($model, $record, $type): bool {
            $entity = $model::query()->lockForUpdate()->findOrFail($record);
            Gate::authorize('delete', $entity);
            $hasDependents = match ($type) {
                'campuses' => $entity->offices()->exists(),
                'offices' => $entity->employees()->exists(),
                'categories', 'accounts', 'units' => $entity->items()->exists(),
                default => false,
            };
            if ($hasDependents) {
                return false;
            }
            $entity->delete();

            return true;
        });
        if (! $archived) {
            return back()->withErrors(['record' => 'This record has active dependent records and cannot be archived.']);
        }

        return redirect()->route('master-data.index', ['type' => $type])->with('status', 'Record archived.');
    }

    private function options(array $definition): array
    {
        $options = [];
        foreach ($definition['fields'] as $name => $field) {
            if (! empty($field['admin_only']) && ! auth()->user()->hasRole(Roles::ADMIN)) {
                continue;
            }
            if (isset($field['options'])) {
                $model = $field['options'];
                $options[$name] = match ($model) {
                    Office::class => Office::with('campus')->orderBy('name')->get()
                        ->mapWithKeys(fn (Office $office) => [$office->id => $office->name.' - '.$office->campus->name]),
                    User::class => User::when(! config('spms.accounting_enabled', false),
                        fn ($query) => $query->whereDoesntHave('roles', fn ($query) => $query->where('name', Roles::ACCOUNTING)->where('guard_name', 'web')))
                        ->orderBy('name')->get()
                        ->mapWithKeys(fn (User $user) => [$user->id => $user->name.' ('.$user->email.')']),
                    default => $model::query()->orderBy('name')->pluck('name', 'id'),
                };
            } elseif (isset($field['choices'])) {
                $options[$name] = collect($field['choices']);
            }
        }

        return $options;
    }
}
