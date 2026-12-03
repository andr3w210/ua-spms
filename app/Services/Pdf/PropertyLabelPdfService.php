<?php

namespace App\Services\Pdf;

use App\Models\PropertyRecord;
use App\Models\Setting;
use App\Models\User;
use App\Support\Pdf\PdfOfficeFilter;
use App\Support\Roles;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class PropertyLabelPdfService
{
    public function __construct(private FormPdfService $pdf) {}

    public function download(array $filters, User $actor): Response
    {
        Gate::forUser($actor)->authorize('viewAny', PropertyRecord::class);
        $filters = PdfOfficeFilter::restrict($filters, $actor);
        $query = PropertyRecord::query()->with(['item', 'currentAssignment.employee', 'currentAssignment.office'])
            ->whereIn('classification', ['ppe', 'semi_expendable_low', 'semi_expendable_high']);

        if (! empty($filters['record_id'])) {
            $record = $query->whereKey($filters['record_id'])->firstOrFail();
            Gate::forUser($actor)->authorize('view', $record);
            $records = collect([$record]);
        } else {
            if (($filters['classification'] ?? '') === 'semi') {
                $query->whereIn('classification', ['semi_expendable_low', 'semi_expendable_high']);
            } elseif (! empty($filters['classification'])) {
                $query->where('classification', $filters['classification']);
            }
            if (! empty($filters['fund_id'])) $query->where('fund_id', $filters['fund_id']);
            if (! empty($filters['office_id'])) {
                $query->whereHas('currentAssignment', fn ($q) => $q->where('office_id', $filters['office_id']));
            }
            $records = $query->orderBy('property_number')->get();
            foreach ($records as $record) Gate::forUser($actor)->authorize('view', $record);
        }
        abort_if($records->isEmpty(), 404);

        $size = Setting::where('key', 'property_label_size')->value('value') ?: '50x25';
        abort_unless(in_array($size, ['50x25', '70x35', '100x50'], true), 503, 'Property label size setting is invalid.');
        [$width, $height] = array_map('intval', explode('x', $size));
        [$columns, $rowsPerPage] = match ($size) {
            '50x25' => [3, 10],
            '70x35' => [2, 7],
            default => [1, 5],
        };
        $items = $records->map(function (PropertyRecord $record): array {
            $url = $record->classification === 'ppe'
                ? route('ppe.show', $record, true)
                : route('semi-expendable.show', $record, true);

            return [
                'property_number' => $record->property_number,
                'description' => $record->item?->description ?: $record->item?->name,
                'office' => $record->currentAssignment?->office?->name,
                'qr_target' => $url,
                'qr_svg' => (string) QrCode::format('svg')->size(180)->margin(0)->generate($url),
            ];
        })->all();
        $pages = array_chunk($items, $columns * $rowsPerPage);

        return $this->pdf->download('pdf.forms.property-labels', [
            'pages' => $pages,
            'labelWidth' => $width,
            'labelHeight' => $height,
            'columns' => $columns,
            'filters' => $filters,
        ], 'property-labels.pdf', 'Property QR Labels', $records->first(), $actor,
            [...$filters, 'property_record_ids' => $records->pluck('id')->all(), 'label_size' => $size], 'A4', 'portrait');
    }
}
