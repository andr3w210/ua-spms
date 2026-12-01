<?php

namespace App\Services;

use App\Enums\ItemClassification;
use App\Enums\ItemKind;
use App\Models\Setting;
use InvalidArgumentException;
use RuntimeException;

class ItemClassificationService
{
    public function classify(ItemKind $kind, string $unitCost): ItemClassification
    {
        if (! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $unitCost)) {
            throw new InvalidArgumentException('Unit cost must be a nonnegative amount with at most two decimal places.');
        }

        if ($kind === ItemKind::Supply) {
            return ItemClassification::Supply;
        }

        $settings = Setting::whereIn('key', ['semi_expendable_low_value_max', 'ppe_min'])->pluck('value', 'key');
        $lowMaximum = $settings->get('semi_expendable_low_value_max');
        $ppeMinimum = $settings->get('ppe_min');
        if (! is_string($lowMaximum) || ! is_string($ppeMinimum)
            || ! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $lowMaximum)
            || ! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $ppeMinimum)
            || bccomp($lowMaximum, $ppeMinimum, 2) >= 0) {
            throw new RuntimeException('Classification thresholds are missing or invalid.');
        }

        if (bccomp($unitCost, $lowMaximum, 2) <= 0) {
            return ItemClassification::SemiExpendableLow;
        }
        if (bccomp($unitCost, $ppeMinimum, 2) < 0) {
            return ItemClassification::SemiExpendableHigh;
        }

        return ItemClassification::Ppe;
    }
}
