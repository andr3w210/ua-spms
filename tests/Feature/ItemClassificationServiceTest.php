<?php

namespace Tests\Feature;

use App\Enums\ItemClassification;
use App\Enums\ItemKind;
use App\Models\Setting;
use App\Services\ItemClassificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemClassificationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_property_threshold_boundaries_and_supply_mapping(): void
    {
        Setting::create(['key' => 'semi_expendable_low_value_max', 'value' => '5000.00']);
        Setting::create(['key' => 'ppe_min', 'value' => '50000.00']);
        $service = app(ItemClassificationService::class);
        $this->assertSame(ItemClassification::SemiExpendableLow, $service->classify(ItemKind::Property, '5000.00'));
        $this->assertSame(ItemClassification::SemiExpendableHigh, $service->classify(ItemKind::Property, '5000.01'));
        $this->assertSame(ItemClassification::SemiExpendableHigh, $service->classify(ItemKind::Property, '49999.99'));
        $this->assertSame(ItemClassification::Ppe, $service->classify(ItemKind::Property, '50000.00'));
        $this->assertSame(ItemClassification::Supply, $service->classify(ItemKind::Supply, '50000.00'));
    }

    public function test_invalid_or_missing_thresholds_fail_explicitly(): void
    {
        $this->expectException(\RuntimeException::class);
        app(ItemClassificationService::class)->classify(ItemKind::Property, '1.00');
    }
}
