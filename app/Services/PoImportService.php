<?php

namespace App\Services;

use App\Models\Supplier;
use App\Models\Unit;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

class PoImportService
{
    public function diagnostics(array $data): array
    {
        $errors = [];
        if (($data['supplier'] ?? '') === '' || ! Supplier::where('name', $data['supplier'])->exists()) {
            $errors[] = 'Supplier is missing or unknown; select or create one.';
        }
        if (empty($data['items'])) {
            $errors[] = 'No item lines were found.';
        }
        foreach ($data['items'] as $line) {
            $row = $line['source_row'];
            if ($line['description'] === '') {
                $errors[] = "Row {$row}: description is missing.";
            }
            if ($line['unit'] === '') {
                $errors[] = "Row {$row}: unit is missing.";
            } elseif (! Unit::where('name', $line['unit'])->orWhere('abbreviation', $line['unit'])->exists()) {
                $errors[] = "Row {$row}: unit is unknown; select or create one.";
            }
            if (! preg_match('/^\d{1,9}(?:\.\d{1,3})?$/', $line['quantity']) || bccomp($line['quantity'], '0', 3) <= 0) {
                $errors[] = "Row {$row}: quantity must be greater than zero.";
            } elseif (! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $line['unit_cost'])
                || ! preg_match('/^\d{1,16}(?:\.\d{1,2})?$/', $line['total'])) {
                $errors[] = "Row {$row}: unit cost and total must be valid amounts.";
            } elseif (bccomp(bcadd(bcmul($line['quantity'], $line['unit_cost'], 5), '0.005', 2), $line['total'], 2) !== 0) {
                $errors[] = "Row {$row}: total does not match quantity times unit cost.";
            }
        }

        return $errors;
    }

    /**
     * Read the Appendix 61-style six-column layout. No records are persisted.
     */
    public function parse(string $path): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path, ['Xls', 'Xlsx', 'Csv']);
            $info = $reader->listWorksheetInfo($path);
            if (count($info) !== 1 || $info[0]['totalRows'] > 500 || $info[0]['totalColumns'] > 20) {
                throw new RuntimeException('The PO must contain one sheet of at most 500 rows and 20 columns.');
            }
            $reader->setReadDataOnly(true);
            $workbook = $reader->load($path);
        } catch (ReaderException $exception) {
            throw new RuntimeException('The PO file could not be read as XLS, XLSX, or CSV.', previous: $exception);
        }

        try {
            $sheet = $workbook->getSheet(0);
            $headers = ['A15' => 'Stock/ Property No.', 'B15' => 'Unit', 'C15' => 'Description', 'D15' => 'Quantity', 'E15' => 'Unit Cost', 'F15' => 'Amount'];
            foreach ($headers as $cell => $expected) {
                if (strcasecmp(trim($this->cell($sheet, $cell)), $expected) !== 0) {
                    throw new RuntimeException('The PO layout does not match the documented Appendix 61 template.');
                }
            }

            $footer = null;
            for ($row = 16; $row <= min(500, $sheet->getHighestDataRow()); $row++) {
                if (stripos($this->cell($sheet, 'A'.$row), 'Total Amount in Words') !== false) {
                    $footer = $row;
                    break;
                }
            }
            if ($footer === null) {
                throw new RuntimeException('The PO is missing its Total Amount in Words footer.');
            }

            $items = [];
            for ($row = 16; $row < $footer; $row++) {
                $cells = [];
                foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $column) {
                    $cells[] = $this->cell($sheet, $column.$row);
                }
                if (count(array_filter($cells, fn ($value) => $value !== '')) === 0) {
                    continue;
                }
                $items[] = [
                    'source_row' => $row,
                    'stock_number' => $cells[0], 'unit' => $cells[1], 'description' => $cells[2],
                    'quantity' => $cells[3], 'unit_cost' => $cells[4], 'total' => $cells[5],
                ];
            }

            return [
                'supplier' => $this->label($sheet, 'A7', 'Supplier'),
                'po_number' => $this->label($sheet, 'D7', 'P.O. No.'),
                'po_date' => $this->label($sheet, 'D8', 'Date'),
                'mode_of_procurement' => $this->label($sheet, 'D9', 'Mode of Procurement'),
                'delivery_place' => $this->label($sheet, 'A13', 'Place of Delivery'),
                'delivery_date' => $this->label($sheet, 'A14', 'Date of Delivery'),
                'fund_cluster' => $this->label($sheet, 'A'.($footer + 13), 'Fund Cluster'),
                'items' => $items,
            ];
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    private function cell(Worksheet $sheet, string $address): string
    {
        $cell = $sheet->getCell($address);
        if ($cell->isFormula()) {
            throw new RuntimeException("Formula at {$address} is not supported; use its numeric value.");
        }
        $value = $cell->getValue();
        if ($value === null) {
            return '';
        }
        if (! is_scalar($value)) {
            throw new RuntimeException("Unsupported value at {$address}.");
        }

        return trim((string) $value);
    }

    private function label(Worksheet $sheet, string $address, string $label): string
    {
        $value = $this->cell($sheet, $address);
        if (! preg_match('/^'.preg_quote($label, '/').'\s*:\s*(.*)$/i', $value, $match)) {
            throw new RuntimeException("Expected {$label}: in cell {$address}.");
        }

        return trim($match[1], " \t\n\r\0\x0B_");
    }
}
