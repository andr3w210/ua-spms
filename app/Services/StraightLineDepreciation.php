<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

class StraightLineDepreciation
{
    public function amount(
        string $cost,
        string $residual,
        int $usefulLifeMonths,
        CarbonImmutable $availableDate,
        CarbonImmutable $period,
    ): string {
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $cost)
            || ! preg_match('/^\d+(?:\.\d{1,2})?$/', $residual)
            || $usefulLifeMonths < 1
            || bccomp($residual, $cost, 2) > 0) {
            throw new InvalidArgumentException('Invalid depreciation cost, residual value, or useful life.');
        }

        $firstMonth = $availableDate->startOfMonth();
        if ($availableDate->day > 15) {
            $firstMonth = $firstMonth->addMonth();
        }
        $month = $period->startOfMonth();
        if ($month->lessThan($firstMonth)) {
            return '0.00';
        }

        $number = ($month->year - $firstMonth->year) * 12 + $month->month - $firstMonth->month + 1;
        if ($number > $usefulLifeMonths) {
            return '0.00';
        }

        $base = bcsub($cost, $residual, 2);
        $cumulative = fn (int $months): string => bcadd(
            bcdiv(bcmul($base, (string) $months, 2), (string) $usefulLifeMonths, 3),
            '0.005',
            2,
        );

        return bcsub($cumulative($number), $cumulative($number - 1), 2);
    }
}
