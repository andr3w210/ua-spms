<?php

namespace App\Support\Pdf;

class PdfPagination
{
    public static function pages(array $lines, int $rowsPerPage): array
    {
        if ($rowsPerPage < 1) {
            throw new \InvalidArgumentException('Rows per page must be positive.');
        }

        $chunks = array_chunk(array_values($lines), $rowsPerPage);
        if ($chunks === []) {
            $chunks = [[]];
        }

        $totalPages = count($chunks);

        return array_map(function (array $pageLines, int $index) use ($rowsPerPage, $totalPages): array {
            $rows = $pageLines;
            while (count($rows) < $rowsPerPage) {
                $rows[] = null;
            }

            return [
                'rows' => $rows,
                'page' => $index + 1,
                'pages' => $totalPages,
                'is_last' => $index + 1 === $totalPages,
            ];
        }, $chunks, array_keys($chunks));
    }
}
