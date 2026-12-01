<?php

namespace App\Providers;

use App\Models\Setting;
use App\Models\PurchaseOrder;
use App\Policies\MasterDataPolicy;
use App\Policies\SettingPolicy;
use App\Policies\PurchaseOrderPolicy;
use App\Support\MasterData;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (MasterData::types() as $definition) {
            Gate::policy($definition['model'], MasterDataPolicy::class);
        }
        Gate::policy(Setting::class, SettingPolicy::class);
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);
    }
}
