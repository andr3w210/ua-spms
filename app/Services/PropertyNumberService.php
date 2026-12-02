<?php

namespace App\Services;

use App\Models\PropertyNumberSequence;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

class PropertyNumberService
{
    public function nextSemiExpendable(int $year): string
    {
        return $this->next('SEMI', 'semi_property_number_format', $year);
    }

    public function nextPpe(int $year): string
    {
        return $this->next('PPE', 'ppe_property_number_format', $year);
    }

    private function next(string $type, string $setting, int $year): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Property numbers require an open transaction.');
        }

        $format = Setting::where('key', $setting)->lockForUpdate()->value('value');
        if (! is_string($format) || ! preg_match('/^[A-Za-z0-9_-]{1,100}$/', $format)
            || substr_count($format, 'YEAR') !== 1 || substr_count($format, 'SERIAL') !== 1) {
            throw new RuntimeException('The '.$type.' property number format is missing or invalid.');
        }

        $now = now();
        DB::table('property_number_sequences')->upsert(
            [['property_type' => $type, 'year' => $year, 'last_number' => 0, 'created_at' => $now, 'updated_at' => $now]],
            ['property_type', 'year'],
            ['property_type']
        );
        $sequence = PropertyNumberSequence::where('property_type', $type)->where('year', $year)->lockForUpdate()->firstOrFail();
        $sequence->last_number++;
        $sequence->save();

        return str_replace(['YEAR', 'SERIAL'], [(string) $year, str_pad((string) $sequence->last_number, 4, '0', STR_PAD_LEFT)], $format);
    }
}
