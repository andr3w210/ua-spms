<?php

namespace App\Exports;

use App\Support\Excel\ExcelTextSanitizer;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\DefaultValueBinder;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class ReportSpreadsheetExport extends DefaultValueBinder implements
    FromArray,
    WithHeadings,
    WithCustomStartCell,
    WithColumnFormatting,
    WithEvents,
    WithTitle,
    WithCustomValueBinder,
    ShouldAutoSize
{
    public function __construct(
        private string $title,
        private array $headings,
        private array $rows,
        private array $numericColumns,
        private array $metadata,
    ) {}

    public function array(): array { return $this->rows; }

    public function headings(): array { return $this->headings; }

    public function startCell(): string { return 'A7'; }

    public function title(): string { return mb_substr($this->title, 0, 31); }

    public function columnFormats(): array
    {
        $formats = [];
        foreach ($this->numericColumns as $column => $format) $formats[$column] = $format;
        return $formats;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($cell->getRow() >= 8 && in_array($cell->getColumn(), array_keys($this->numericColumns), true)
            && $value !== null && $value !== '' && is_numeric($value)) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_NUMERIC);
            return true;
        }

        return parent::bindValue($cell, ExcelTextSanitizer::sanitize($value));
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $sheet->setCellValue('A1', ExcelTextSanitizer::sanitize($this->title));
            $sheet->setCellValue('A2', 'Entity Name: '.ExcelTextSanitizer::sanitize($this->metadata['entity_name'] ?? ''));
            $sheet->setCellValue('A3', 'Fund Cluster: '.ExcelTextSanitizer::sanitize($this->metadata['fund_cluster'] ?? ''));
            $sheet->setCellValue('A4', 'Period: '.ExcelTextSanitizer::sanitize($this->metadata['period'] ?? ''));
            $sheet->setCellValue('A5', 'Exported by: '.ExcelTextSanitizer::sanitize($this->metadata['exported_by'] ?? '').' | Exported at: '.($this->metadata['exported_at'] ?? ''));
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A2:A5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle('A7:'.$sheet->getHighestColumn().'7')->getFont()->setBold(true);
            foreach ($this->numericColumns as $column => $format) {
                $sheet->getStyle($column.'8:'.$column.$sheet->getHighestRow())->getNumberFormat()->setFormatCode($format);
            }
            $sheet->freezePane('A8');
            $sheet->setAutoFilter('A7:'.$sheet->getHighestColumn().max(7, $sheet->getHighestRow()));
        }];
    }
}
