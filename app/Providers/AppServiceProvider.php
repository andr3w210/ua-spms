<?php

namespace App\Providers;

use App\Models\Iar;
use App\Models\Disposal;
use App\Models\Document;
use App\Models\PhysicalCount;
use App\Models\PropertyRecord;
use App\Models\PurchaseOrder;
use App\Models\Ris;
use App\Models\Setting;
use App\Policies\IarPolicy;
use App\Policies\DisposalPolicy;
use App\Policies\DocumentPolicy;
use App\Policies\MasterDataPolicy;
use App\Policies\PropertyRecordPolicy;
use App\Policies\PurchaseOrderPolicy;
use App\Policies\RisPolicy;
use App\Policies\SettingPolicy;
use App\Policies\SupplyDocumentPolicy;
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
        Gate::policy(Iar::class, IarPolicy::class);
        Gate::policy(Ris::class, RisPolicy::class);
        Gate::policy(PhysicalCount::class, SupplyDocumentPolicy::class);
        Gate::policy(PropertyRecord::class, PropertyRecordPolicy::class);
        Gate::policy(Disposal::class, DisposalPolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
    }
}
