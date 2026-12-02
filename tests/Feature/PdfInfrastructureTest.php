<?php

namespace Tests\Feature;

use App\Support\Pdf\PdfFormStatus;
use App\Support\Pdf\PdfNumberFormatter;
use App\Support\Pdf\PdfPagination;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PdfInfrastructureTest extends TestCase
{
    public function test_bcmath_values_are_formatted_without_float_conversion(): void
    {
        $this->assertSame('1,234,567,890,123,456,789.01', PdfNumberFormatter::money('1234567890123456789.01'));
        $this->assertSame('0.01', PdfNumberFormatter::money('0.005'));
        $this->assertSame('-1,234.568', PdfNumberFormatter::quantity('-1234.5675'));
        $this->assertSame('0.000', PdfNumberFormatter::quantity('-0.0004'));
    }

    public function test_number_formatter_rejects_non_decimal_input(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PdfNumberFormatter::money('1e6');
    }

    public function test_watermark_distinguishes_draft_posted_and_reversed_documents(): void
    {
        $this->assertSame('DRAFT - NOT POSTED', PdfFormStatus::watermark('draft', false));
        $this->assertNull(PdfFormStatus::watermark('posted', false));
        $this->assertSame('REVERSED', PdfFormStatus::watermark('posted', true));
    }

    public function test_pagination_pads_short_pages_and_marks_only_the_last_page(): void
    {
        $pages = PdfPagination::pages(range(1, 5), 3);

        $this->assertCount(2, $pages);
        $this->assertCount(3, $pages[0]['rows']);
        $this->assertCount(3, $pages[1]['rows']);
        $this->assertFalse($pages[0]['is_last']);
        $this->assertTrue($pages[1]['is_last']);
        $this->assertNull($pages[1]['rows'][2]);
    }
}
