<?php

namespace App\Services\Pdf;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class FormPdfService
{
    public function download(
        string $view,
        array $data,
        string $filename,
        string $paper = 'A4',
        string $orientation = 'portrait',
    ): Response {
        return Pdf::loadView($view, $data)
            ->setPaper($paper, $orientation)
            ->download($filename);
    }
}
