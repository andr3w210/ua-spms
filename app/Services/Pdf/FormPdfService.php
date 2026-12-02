<?php

namespace App\Services\Pdf;

use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;

class FormPdfService
{
    public function download(
        string $view,
        array $data,
        string $filename,
        string $formCode,
        Model $subject,
        User $actor,
        array $filters = [],
        string $paper = 'A4',
        string $orientation = 'portrait',
    ): Response {
        $response = Pdf::loadHTML($this->renderHtml($view, $data))
            ->setPaper($paper, $orientation)
            ->download($filename);

        activity()
            ->causedBy($actor)
            ->performedOn($subject)
            ->withProperties(['form_code' => $formCode, 'format' => 'pdf', 'filters' => $filters])
            ->log('Generated PDF form');

        return $response;
    }

    public function renderHtml(string $view, array $data): string
    {
        return view($view, $data)->render();
    }
}
