<?php

namespace App\Http\Controllers;

use App\Http\Requests\SettingsUpdateRequest;
use App\Models\Setting;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SettingsController extends Controller
{
    private const FIELDS = [
        'entity_name' => 'Entity name',
        'semi_expendable_low_value_max' => 'Low-value semi-expendable maximum (inclusive)',
        'ppe_min' => 'PPE minimum (inclusive)',
        'depreciation_residual_percent' => 'Residual value (%)',
        'semi_property_number_format' => 'Semi-expendable property number format',
        'ppe_property_number_format' => 'PPE property number format',
        'property_label_size' => 'Property label size (mm, width x height)',
    ];

    public function edit(): View
    {
        Gate::authorize('manage', Setting::class);
        $settings = Setting::whereIn('key', array_keys(self::FIELDS))->pluck('value', 'key');
        abort_if($settings->count() !== count(self::FIELDS), 503, 'Required settings are missing; run the database seeder.');

        return view('settings.edit', [
            'fields' => self::FIELDS,
            'settings' => $settings,
            'depreciationActor' => Setting::where('key', 'depreciation_actor_user_id')->value('value'),
            'depreciationActors' => User::role(Roles::settingsActorRoles())->whereHas('employee')->orderBy('name')->get(),
        ]);
    }

    public function update(SettingsUpdateRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            foreach ($request->validated() as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => (string) $value]);
            }
        });

        return redirect()->route('settings.edit')->with('status', 'Settings updated.');
    }
}
