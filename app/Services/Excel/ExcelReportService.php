<?php

namespace App\Services\Excel;

use App\Exports\ReportSpreadsheetExport;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExcelReportService
{
    public function download(
        string $title,
        array $headings,
        array $rows,
        array $numericColumns,
        string $filename,
        string $formCode,
        Model $subject,
        User $actor,
        array $filters,
        string $fundCluster = '',
        string $period = '',
    ): BinaryFileResponse {
        $response = Excel::download(new ReportSpreadsheetExport($title, $headings, $rows, $numericColumns, [
            'entity_name' => Setting::where('key', 'entity_name')->value('value') ?? '',
            'fund_cluster' => $fundCluster,
            'period' => $period,
            'exported_by' => $actor->name,
            'exported_at' => now()->toDateTimeString(),
        ]), $filename);

        activity()->causedBy($actor)->performedOn($subject)
            ->withProperties(['form_code' => $formCode, 'format' => 'xlsx', 'filters' => $filters])
            ->log('Generated Excel report');

        return $response;
    }
}
