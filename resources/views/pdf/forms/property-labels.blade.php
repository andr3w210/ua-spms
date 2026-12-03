@extends('pdf.layout', ['appendix' => '', 'title' => 'PROPERTY QR LABELS', 'pageMargins' => '8mm'])
@section('content')
<style>
    @page { size: A4 portrait; margin: 8mm; }
    .label-grid { display: table; width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 1mm; }
    .label-row { display: table-row; }
    .label { display: table-cell; border: .3pt solid #888; width: {{ $labelWidth }}mm; height: {{ $labelHeight }}mm; padding: 1.2mm; vertical-align: middle; }
    .label-inner { display: table; width: 100%; }
    .qr { display: table-cell; width: 22mm; vertical-align: middle; }
    .qr svg { width: 20mm; height: 20mm; }
    .label-text { display: table-cell; vertical-align: middle; font-size: 7pt; overflow-wrap: break-word; }
    .number { font-weight: bold; font-size: 8pt; }
    .page-break { page-break-after: always; }
</style>
@foreach ($pages as $page)
    <div class="label-grid">
        @foreach (array_chunk($page, $columns) as $row)
            <div class="label-row">
                @foreach ($row as $label)
                    <div class="label" data-qr-target="{{ $label['qr_target'] }}">
                        <div class="label-inner"><div class="qr">{!! $label['qr_svg'] !!}</div><div class="label-text">
                            <div class="number">{{ $label['property_number'] }}</div>
                            <div>{{ $label['description'] }}</div>
                            <div>{{ $label['office'] }}</div>
                        </div></div>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
    @if (! $loop->last)<div class="page-break"></div>@endif
@endforeach
@endsection
