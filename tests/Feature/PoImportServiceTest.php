<?php

namespace Tests\Feature;

use App\Services\PoImportService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PoImportServiceTest extends TestCase
{
    public function test_appendix_layout_is_read_from_all_supported_formats(): void
    {
        foreach (['Xls', 'Xlsx', 'Csv'] as $format) {
            $book = new Spreadsheet;
            $sheet = $book->getActiveSheet();
            foreach ([
                'A7' => 'Supplier: Example Supplier', 'D7' => 'P.O. No.: PO-1',
                'D8' => 'Date: 2026-12-01', 'D9' => 'Mode of Procurement: Public Bidding',
                'A13' => 'Place of Delivery: Sibalom', 'A14' => 'Date of Delivery: 2026-12-20',
                'A15' => 'Stock/ Property No.', 'B15' => 'Unit', 'C15' => 'Description',
                'D15' => 'Quantity', 'E15' => 'Unit Cost', 'F15' => 'Amount',
                'B16' => 'piece', 'C16' => 'Desk', 'D16' => '2', 'E16' => '5000.00',
                'F16' => '10000.00', 'A32' => '(Total Amount in Words)', 'A45' => 'Fund Cluster: 01',
            ] as $cell => $value) {
                $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
            }
            $file = tempnam(sys_get_temp_dir(), 'spms-po-');
            try {
                $writer = match ($format) {
                    'Xls' => new Xls($book),
                    'Xlsx' => new Xlsx($book),
                    'Csv' => new Csv($book),
                };
                $writer->save($file);
                $result = app(PoImportService::class)->parse($file);
                $this->assertSame('Example Supplier', $result['supplier']);
                $this->assertSame('PO-1', $result['po_number']);
                $this->assertSame('01', $result['fund_cluster']);
                $this->assertSame('Desk', $result['items'][0]['description']);
                $this->assertSame(16, $result['items'][0]['source_row']);
            } finally {
                $book->disconnectWorksheets();
                unlink($file);
            }
        }
    }

    public function test_unexpected_layout_is_not_silently_imported(): void
    {
        $book = new Spreadsheet;
        $file = tempnam(sys_get_temp_dir(), 'spms-po-');
        try {
            (new Xlsx($book))->save($file);
            $this->expectException(\RuntimeException::class);
            app(PoImportService::class)->parse($file);
        } finally {
            $book->disconnectWorksheets();
            unlink($file);
        }
    }
}
