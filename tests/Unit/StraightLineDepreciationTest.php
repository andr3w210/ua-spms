<?php

namespace Tests\Unit;

use App\Services\StraightLineDepreciation;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class StraightLineDepreciationTest extends TestCase
{
    public function test_coa_cutoff_determines_the_first_month(): void
    {
        $calculator = new StraightLineDepreciation;
        $january = CarbonImmutable::parse('2026-01-31');
        $february = CarbonImmutable::parse('2026-02-28');

        $this->assertSame('95.00', $calculator->amount('1200.00', '60.00', 12, CarbonImmutable::parse('2026-01-15'), $january));
        $this->assertSame('0.00', $calculator->amount('1200.00', '60.00', 12, CarbonImmutable::parse('2026-01-16'), $january));
        $this->assertSame('95.00', $calculator->amount('1200.00', '60.00', 12, CarbonImmutable::parse('2026-01-16'), $february));
    }

    public function test_rounding_preserves_the_residual_value_and_stops_after_useful_life(): void
    {
        $calculator = new StraightLineDepreciation;
        $date = CarbonImmutable::parse('2026-01-01');
        $this->assertSame('0.33', $calculator->amount('1.00', '0.00', 3, $date, $date));
        $this->assertSame('0.34', $calculator->amount('1.00', '0.00', 3, $date, $date->addMonth()));
        $this->assertSame('0.33', $calculator->amount('1.00', '0.00', 3, $date, $date->addMonths(2)));
        $this->assertSame('0.00', $calculator->amount('1.00', '0.00', 3, $date, $date->addMonths(3)));
    }

    public function test_invalid_estimates_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new StraightLineDepreciation)->amount('10.00', '11.00', 12, CarbonImmutable::now(), CarbonImmutable::now());
    }
}
